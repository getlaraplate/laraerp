<?php

declare(strict_types=1);

namespace Laraplate\ERP\Console;

use Illuminate\Validation\ValidationException;
use Laraplate\Core\Overrides\Command;
use Laraplate\ERP\Casts\EInvoiceSubmissionStatus;
use Laraplate\ERP\Contracts\EInvoiceProvider;
use Laraplate\ERP\Jobs\SubmitEInvoiceJob;
use Laraplate\ERP\Models\EInvoiceSubmission;
use Laraplate\ERP\Services\EInvoice\EInvoiceSubmissionService;
use Override;
use Symfony\Component\Console\Command\Command as BaseCommand;
use Throwable;

final class EInvoiceRefreshStatusesCommand extends Command
{
    #[Override]
    protected $signature = 'erp:einvoice:refresh-statuses
        {--company= : Restrict polling to one company id}
        {--provider= : Restrict polling to one provider code; defaults to the configured provider}
        {--limit=50 : Maximum submissions to refresh}
        {--dry-run : Show matching submissions without contacting the provider}';

    #[Override]
    protected $description = 'Refresh open ERP e-invoice submissions through the configured provider and re-dispatch stuck queued ones <fg=yellow>(💼 Laraplate\ERP)</fg=yellow>';

    public function __construct(
        private readonly EInvoiceSubmissionService $submission_service,
        private readonly EInvoiceProvider $provider,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $provider_code = $this->providerCodeOption() ?: $this->provider->code();
        $limit = max(1, min(500, (int) $this->option('limit')));
        $company_id = $this->option('company');
        $requeue_after_minutes = max(1, (int) config('erp.einvoice.requeue_queued_after_minutes', 30));

        $stale_query = EInvoiceSubmission::query()
            ->where('provider_code', $provider_code)
            ->where('status', EInvoiceSubmissionStatus::Queued->value)
            ->where('updated_at', '<=', now()->subMinutes($requeue_after_minutes))
            ->oldest('id')
            ->limit($limit);

        $query = EInvoiceSubmission::query()
            ->where('provider_code', $provider_code)
            ->where('status', EInvoiceSubmissionStatus::Submitted->value)
            ->whereNotNull('external_id')
            ->oldest('id')
            ->limit($limit);

        if (is_numeric($company_id)) {
            $stale_query->where('company_id', (int) $company_id);
            $query->where('company_id', (int) $company_id);
        }

        /** @var list<int> $stale_ids */
        $stale_ids = $stale_query->pluck('id')->map(static fn (int|string $id): int => (int) $id)->all();
        $submissions = $query->get();

        if ((bool) $this->option('dry-run')) {
            $this->info(sprintf('Matched %d stale queued e-invoice submissions for provider [%s].', count($stale_ids), $provider_code));
            $this->info(sprintf('Matched %d open e-invoice submissions for provider [%s].', $submissions->count(), $provider_code));

            return BaseCommand::SUCCESS;
        }

        foreach ($stale_ids as $stale_id) {
            SubmitEInvoiceJob::dispatch($stale_id);
        }

        $this->info(sprintf('Dispatch attempted for %d e-invoice submissions queued for more than %d minutes.', count($stale_ids), $requeue_after_minutes));

        $refreshed = 0;
        $failed = 0;

        foreach ($submissions as $submission) {
            try {
                $this->submission_service->refresh($submission);
                $refreshed++;
            } catch (ValidationException $exception) {
                $failed++;
                $this->warn(sprintf('Submission %d skipped: %s', $submission->id, $exception->getMessage()));
            } catch (Throwable $exception) {
                $failed++;
                $this->error(sprintf('Submission %d failed: %s', $submission->id, $exception->getMessage()));
            }
        }

        $this->info(sprintf('Refreshed %d e-invoice submissions; %d failed.', $refreshed, $failed));

        return $failed === 0 ? BaseCommand::SUCCESS : BaseCommand::FAILURE;
    }

    private function providerCodeOption(): ?string
    {
        $provider = $this->option('provider');

        return is_string($provider) && mb_trim($provider) !== '' ? $provider : null;
    }
}
