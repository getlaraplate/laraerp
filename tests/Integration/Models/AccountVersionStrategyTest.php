<?php

declare(strict_types=1);

use Laraplate\Core\Enums\VersionStrategy;
use Laraplate\ERP\Models\Account;

it('forces DIFF versioning on Account regardless of settings', function (): void {
    $reflection = new ReflectionClass(Account::class);
    $defaults = $reflection->getDefaultProperties();

    expect($defaults)->toHaveKey('versionStrategy')
        ->and($defaults['versionStrategy'])->toBe(VersionStrategy::DIFF);
});
