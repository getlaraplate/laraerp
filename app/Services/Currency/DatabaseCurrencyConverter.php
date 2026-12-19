<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Currency;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Laraplate\ERP\Contracts\CurrencyConverter;
use Laraplate\ERP\Exceptions\UnsupportedCurrencyConversionException;
use Laraplate\ERP\Models\ExchangeRate;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Override;

final class DatabaseCurrencyConverter implements CurrencyConverter
{
    #[Override]
    public function convert(Model $owner, string $fromCurrency, string $toCurrency, float|string|int $amount, ?DateTimeInterface $at = null): array
    {
        $rate = $this->getRate($owner, $fromCurrency, $toCurrency, $at);

        return [
            'rate' => $rate,
            'amount' => round((float) $amount * $rate, 4),
        ];
    }

    #[Override]
    public function getRate(Model $owner, string $fromCurrency, string $toCurrency, ?DateTimeInterface $at = null): float
    {
        $from = mb_strtoupper(mb_trim($fromCurrency));
        $to = mb_strtoupper(mb_trim($toCurrency));

        if ($from === $to) {
            return 1.0;
        }

        $date = $at?->format('Y-m-d') ?? now()->toDateString();
        $models = ConnectionScopedModels::for($owner);
        $direct = $this->latestRate($models, $from, $to, $date);

        if ($direct !== null) {
            return $direct;
        }

        $inverse = $this->latestRate($models, $to, $from, $date);

        if ($inverse !== null && $inverse > 0.0) {
            return round(1 / $inverse, 8);
        }

        throw UnsupportedCurrencyConversionException::between($from, $to);
    }

    private function latestRate(ConnectionScopedModels $models, string $from, string $to, string $date): ?float
    {
        $rate = $models->query(ExchangeRate::class)
            ->where('from_currency', $from)
            ->where('to_currency', $to)
            ->whereDate('rate_date', '<=', $date)
            ->latest('rate_date')
            ->latest('id')
            ->value('rate');

        return is_numeric($rate) ? (float) $rate : null;
    }
}
