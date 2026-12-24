<?php

declare(strict_types=1);

use Laraplate\ERP\Exceptions\UnsupportedCurrencyConversionException;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Services\Currency\NoopCurrencyConverter;

it('returns identity rate and amount when source and target currency match', function (): void {
    $converter = new NoopCurrencyConverter();

    $result = $converter->convert(new Company, 'EUR', 'EUR', 1234.56);

    expect($result['rate'])->toBe(1.0)
        ->and($result['amount'])->toBe(1234.56);
});

it('is case- and whitespace-insensitive on currency codes', function (): void {
    $converter = new NoopCurrencyConverter();

    expect($converter->getRate(new Company, ' eur ', 'EUR'))->toBe(1.0);
});

it('throws UnsupportedCurrencyConversionException for cross-currency conversion', function (): void {
    $converter = new NoopCurrencyConverter();

    expect(fn () => $converter->convert(new Company, 'EUR', 'USD', 100))
        ->toThrow(UnsupportedCurrencyConversionException::class);
});

it('reports both currency codes in the exception message', function (): void {
    try {
        (new NoopCurrencyConverter())->getRate(new Company, 'EUR', 'USD');
        $this->fail('Expected exception was not thrown.');
    } catch (UnsupportedCurrencyConversionException $exception) {
        expect($exception->getMessage())
            ->toContain('EUR')
            ->and($exception->getMessage())->toContain('USD');
    }
});

it('coerces numeric string amounts to float', function (): void {
    $converter = new NoopCurrencyConverter();

    $result = $converter->convert(new Company, 'EUR', 'EUR', '99.99');

    expect($result['amount'])->toBe(99.99);
});
