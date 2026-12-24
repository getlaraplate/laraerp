<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laraplate\Core\Models\Role;
use Laraplate\Core\Models\User;
use Laraplate\ERP\Casts\PaymentRunStatus;
use Laraplate\ERP\Filament\Resources\PaymentRuns\Actions\PaymentRunActions;
use Laraplate\ERP\Filament\Resources\PaymentRuns\PaymentRunResource;
use Laraplate\ERP\Models\PaymentRun;

uses(RefreshDatabase::class);

it('registers Filament pages for payment runs', function (): void {
    expect(PaymentRunResource::getPages())->toHaveKeys(['index', 'create', 'edit'])
        ->and(PaymentRunResource::getModel())->toBe(PaymentRun::class);
});

it('defines payment run approve export and cancel actions', function (): void {
    expect(PaymentRunActions::approve()->getName())->toBe('approve')
        ->and(PaymentRunActions::exportSepa()->getName())->toBe('export_sepa')
        ->and(PaymentRunActions::exportCbiBonifici()->getName())->toBe('export_cbi_bonifici')
        ->and(PaymentRunActions::cancel()->getName())->toBe('cancel');
});

it('gates payment run resource edits after export', function (): void {
    // PaymentRun is now governed by ERPModelPolicy, so canEdit() consults the
    // Gate through Filament's own panel guard. A superadmin short-circuits the
    // permission check, leaving the status rule as the only thing under test —
    // which is what this test is about.
    $actor = User::factory()->create();
    $actor->assignRole(Role::findOrCreate('superadmin', config('auth.defaults.guard')));
    $this->actingAs($actor, 'admin');

    $draft = new PaymentRun(['status' => PaymentRunStatus::Draft]);
    $exported = new PaymentRun(['status' => PaymentRunStatus::Exported]);

    expect(PaymentRunResource::canEdit($draft))->toBeTrue()
        ->and(PaymentRunResource::canEdit($exported))->toBeFalse();
});
