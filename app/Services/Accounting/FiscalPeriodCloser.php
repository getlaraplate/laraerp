<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Accounting;

use Laraplate\ERP\Exceptions\FiscalPeriodAlreadyClosedException;
use Laraplate\ERP\Exceptions\FiscalYearAlreadyClosedException;
use Laraplate\ERP\Models\FiscalPeriod;
use Laraplate\ERP\Models\FiscalYear;
use Laraplate\ERP\Support\ConnectionScopedTransaction;

/**
 * Closes fiscal periods and whole fiscal years (administrative lock).
 *
 * Journal posting rules will consult `is_closed` in later milestones (M1 journal).
 */
final class FiscalPeriodCloser
{
    public function closePeriod(FiscalPeriod $period): void
    {
        if ($period->is_closed) {
            throw FiscalPeriodAlreadyClosedException::forPeriod($this->modelId($period));
        }

        ConnectionScopedTransaction::run($period, function () use ($period): void {
            $period->is_closed = true;
            $period->setSkipValidation(true);
            $period->save();
        });
    }

    public function reopenPeriod(FiscalPeriod $period): void
    {
        if (! $period->is_closed) {
            return;
        }

        ConnectionScopedTransaction::run($period, function () use ($period): void {
            $period->is_closed = false;
            $period->setSkipValidation(true);
            $period->save();
        });
    }

    public function closeYear(FiscalYear $year): void
    {
        if ($year->is_closed) {
            throw FiscalYearAlreadyClosedException::forYear($this->modelId($year));
        }

        ConnectionScopedTransaction::run($year, function () use ($year): void {
            $year->loadMissing('fiscal_periods');

            foreach ($year->fiscal_periods as $period) {
                if (! $period->is_closed) {
                    $period->is_closed = true;
                    $period->setSkipValidation(true);
                    $period->save();
                }
            }

            $year->is_closed = true;
            $year->setSkipValidation(true);
            $year->save();
        });
    }

    private function modelId(FiscalPeriod|FiscalYear $model): int
    {
        return is_int($model->id) ? $model->id : (int) $model->id;
    }
}
