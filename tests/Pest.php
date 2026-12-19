<?php

declare(strict_types=1);

use Laraplate\ERP\Tests\TestCase;

pest()->extend(TestCase::class)
    ->in(__DIR__ . '/Integration', __DIR__ . '/Feature', __DIR__ . '/Stress');
