<?php

declare(strict_types=1);

use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laraplate\Core\Tests\Support\BackofficeBrowser;
use Laraplate\CRM\Casts\OpportunityStatus;
use Laraplate\CRM\Models\Opportunity;
use Laraplate\CRM\Tests\Support\OpportunityStageTaxonomy;
use Laraplate\ERP\Casts\DocumentType;
use Laraplate\ERP\Casts\QuoteStatus;
use Laraplate\ERP\Filament\Resources\Accounts\Pages\EditAccount;
use Laraplate\ERP\Filament\Resources\DocumentSequences\Pages\CreateDocumentSequence;
use Laraplate\ERP\Filament\Resources\DocumentSequences\Pages\EditDocumentSequence;
use Laraplate\ERP\Filament\Resources\JournalEntries\Pages\EditJournalEntry;
use Laraplate\ERP\Filament\Resources\Quotations\Pages\EditQuotation;
use Laraplate\ERP\Models\Account;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\DocumentSequence;
use Laraplate\ERP\Models\FiscalPeriod;
use Laraplate\ERP\Models\JournalEntry;
use Laraplate\ERP\Models\Party;
use Laraplate\ERP\Models\Quotation;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function editFormsOpportunity(Party $party, string $name): Opportunity
{
    return Opportunity::query()->create([
        'counterparty_id' => $party->counterparty_id,
        'stage_taxonomy_id' => OpportunityStageTaxonomy::insertMinimalId(mb_strtolower($name)),
        'name' => $name,
        'status' => OpportunityStatus::Open,
        'expected_currency_doc' => 'EUR',
        'expected_currency_local' => 'EUR',
        'expected_fx_rate' => 1,
    ]);
}

it('opens an account that has a parent, and offers the accounts by code', function (): void {
    $company = Company::factory()->create();
    $last = Account::factory()->for($company)->create(['code' => '9000']);
    $parent = Account::factory()->for($company)->create(['code' => '1000']);
    $account = Account::factory()->for($company)->create(['code' => '1010', 'parent_id' => $parent->getKey()]);
    BackofficeBrowser::signIn($account, 'select', 'update');

    Livewire::test(EditAccount::class, ['record' => $account->getKey()])
        ->assertSuccessful()
        ->assertFormFieldExists('parent_id', static function (Select $field) use ($account, $last, $parent): bool {
            expect($field->getOptionLabel())->toBe('1000')
                ->and(array_keys($field->getOptions()))->toBe([$parent->getKey(), $account->getKey(), $last->getKey()]);

            return true;
        });
});

it('opens a journal entry that has a period, and offers the periods with their year', function (): void {
    $period = FiscalPeriod::factory()->create();
    $entry = JournalEntry::query()->create(['company_id' => $period->company_id ?? Company::factory()->create()->getKey(), 'fiscal_period_id' => $period->getKey()]);
    $label = "{$period->fiscal_year->year} · period {$period->period_no}";
    BackofficeBrowser::signIn($entry, 'select', 'update');

    Livewire::test(EditJournalEntry::class, ['record' => $entry->getKey()])
        ->assertSuccessful()
        ->assertFormFieldExists('fiscal_period_id', static function (Select $field) use ($label, $period): bool {
            expect($field->getOptionLabel())->toBe($label)
                ->and($field->getOptions())->toBe([$period->getKey() => $label]);

            return true;
        });
});

it('opens a quotation that has an opportunity, and offers those of the same counterparty', function (): void {
    $party = Party::factory()->create();
    $opportunity = editFormsOpportunity($party, 'Ours');
    editFormsOpportunity(Party::factory()->create(), 'Theirs');
    $quotation = Quotation::query()->create([
        'company_id' => $party->company_id,
        'party_id' => $party->getKey(),
        'opportunity_id' => $opportunity->getKey(),
        'currency' => 'EUR',
        'status' => QuoteStatus::Draft,
        'version' => 0,
    ]);
    BackofficeBrowser::signIn($quotation, 'select', 'update');

    Livewire::test(EditQuotation::class, ['record' => $quotation->getKey()])
        ->assertSuccessful()
        ->assertFormFieldExists('opportunity_id', static function (Select $field) use ($opportunity): bool {
            expect($field->getOptionLabel())->toBe('Ours')
                ->and($field->getOptions())->toBe([$opportunity->getKey() => 'Ours'])
                ->and($field->getSearchResults('Our'))->toBe([$opportunity->getKey() => 'Ours'])
                ->and($field->getSearchResults('Their'))->toBe([]);

            return true;
        })
        ->set('data.party_id', null)
        ->assertFormFieldExists('opportunity_id', static fn (Select $field): bool => $field->getOptions() === []);
});

it('saves a document sequence whose prefix and suffix are left empty', function (): void {
    $company = Company::factory()->create();
    BackofficeBrowser::signIn(new DocumentSequence, 'select', 'insert', 'update');

    Livewire::test(CreateDocumentSequence::class)
        ->fillForm(['company_id' => $company->getKey(), 'document_type' => DocumentType::SalesOrder->value, 'fiscal_year' => 2031, 'last_number' => 0, 'padding' => 5])
        ->call('create')
        ->assertHasNoFormErrors();

    $sequence = DocumentSequence::query()->withoutGlobalScopes()->sole();
    expect($sequence->prefix)->toBe('')->and($sequence->suffix)->toBe('');

    Livewire::test(EditDocumentSequence::class, ['record' => $sequence->getKey()])
        ->fillForm(['prefix' => 'N', 'suffix' => 'B'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->fillForm(['prefix' => '', 'suffix' => ''])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($sequence->refresh()->prefix)->toBe('')->and($sequence->suffix)->toBe('');
});
