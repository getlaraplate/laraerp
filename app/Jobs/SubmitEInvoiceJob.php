<?php

declare(strict_types=1);

namespace Laraplate\ERP\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Laraplate\ERP\Models\EInvoiceSubmission;
use Laraplate\ERP\Scopes\BelongsToCompanyScope;
use Laraplate\ERP\Services\EInvoice\EInvoiceSubmissionService;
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

    /**
     * The uniqueness lock expires when `erp:einvoice:refresh-statuses` may re-dispatch a stuck `Queued` row: a job
     * lost while holding the lock (queue flushed, job deleted) must not block that re-dispatch forever. Two jobs for
     * one submission are harmless, because the claim from `Queued` to `Submitted` is atomic.
     */
    public function uniqueFor(): int
    {
        return max(60, (int) config('erp.einvoice.requeue_queued_after_minutes', 30) * 60);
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
