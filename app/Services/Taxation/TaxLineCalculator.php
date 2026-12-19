<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Taxation;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use Laraplate\ERP\Casts\TaxKind;
use Laraplate\ERP\Exceptions\TaxCodeNotActiveException;
use Laraplate\ERP\Exceptions\TaxKindMismatchException;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\TaxCode;
use Laraplate\ERP\Support\ConnectionScopedModels;

/**
 * VAT / withholding math and resolution of active {@see TaxCode} rows at a posting date.
 */
final class TaxLineCalculator
{
    public function resolveActiveAt(Company $company, string $code, DateTimeInterface $on_date): TaxCode
    {
        $row = ConnectionScopedModels::for($company)->query(TaxCode::class)
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('code', $code)
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $on_date)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if ($row === null) {
            throw TaxCodeNotActiveException::forCode($code, $this->companyId($company));
        }

        return $row;
    }

    /**
     * @return array{taxable: string, tax: string, gross: string}
     */
    public function computeVatFromNet(TaxCode $code, string $net_amount): array
    {
        if ($code->kind !== TaxKind::Vat) {
            throw TaxKindMismatchException::expected(TaxKind::Vat->value, $code->kind->value);
        }

        $net = BigDecimal::of($net_amount);
        $rate = BigDecimal::of((string) $code->rate);
        $tax = $net->multipliedBy($rate)->dividedBy('100', 4, RoundingMode::HalfUp);
        $gross = $net->plus($tax);

        return [
            'taxable' => $net->toScale(4)->__toString(),
            'tax' => $tax->toScale(4)->__toString(),
            'gross' => $gross->toScale(4)->__toString(),
        ];
    }

    /**
     * Withholding applied on a gross base (common for labour withholdings).
     *
     * @return array{tax: string, net: string}
     */
    public function computeWithholdingFromGross(TaxCode $code, string $gross_amount): array
    {
        if ($code->kind !== TaxKind::Withholding) {
            throw TaxKindMismatchException::expected(TaxKind::Withholding->value, $code->kind->value);
        }

        $gross = BigDecimal::of($gross_amount);
        $rate = BigDecimal::of((string) $code->rate);
        $tax = $gross->multipliedBy($rate)->dividedBy('100', 4, RoundingMode::HalfUp);

        return [
            'tax' => $tax->toScale(4)->__toString(),
            'net' => $gross->minus($tax)->toScale(4)->__toString(),
        ];
    }

    /**
     * Decimal-exact per-line tax = net * rate / 100, rounded once at scale 4 (HALF_UP).
     *
     * Single source of truth for invoice posting and VAT register line tax; takes a net
     * amount and a percentage rate so it needs neither a TaxKind check nor a TaxCode lookup.
     */
    public function lineTax(string $net_amount, string $rate): string
    {
        return BigDecimal::of($net_amount)
            ->multipliedBy(BigDecimal::of($rate))
            ->dividedBy('100', 4, RoundingMode::HalfUp)
            ->__toString();
    }

    /**
     * @return array{tax_code: string, tax_rate: string, tax_label: string}
     */
    public function snapshotForLine(TaxCode $code): array
    {
        return [
            'tax_code' => $code->code,
            'tax_rate' => $code->rate,
            'tax_label' => $code->label,
        ];
    }

    private function companyId(Company $company): int
    {
        return is_int($company->id) ? $company->id : (int) $company->id;
    }
}
