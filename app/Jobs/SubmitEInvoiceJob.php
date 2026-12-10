<?php

declare(strict_types=1);

namespace Modules\ERP\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\ERP\Models\EInvoiceSubmission;
use Modules\ERP\Scopes\BelongsToCompanyScope;
use Modules\ERP\Services\EInvoice\EInvoiceSubmissionService;
use Throwable;

/**
 * Builds the e-invoice payload and calls the provider for one `Queued` submission, outside any invoice lock.
 * The timeout stays below the 90 s of the `supervisor-default` Horizon supervisor that runs the `default` queue.
 */
final class SubmitEInvoiceJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $timeout = 85;

    public int $tries = 1;

    public function __construct(public readonly int $submissionId)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return (string) $this->submissionId;
    }

    public function handle(EInvoiceSubmissionService $service): void
    {
        $submission = EInvoiceSubmission::query()->withoutGlobalScope(BelongsToCompanyScope::class)->find($this->submissionId);

        if ($submission === null) {
            return;
        }

        $service->process($submission);
    }

    public function failed(Throwable $exception): void
    {
        resolve(EInvoiceSubmissionService::class)->markOutcomeUnknown($this->submissionId);
    }
}
