<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laraplate\CRM\Enums\CRMTables;
use Laraplate\CRM\Models\Contact;
use Laraplate\CRM\Models\Pivot\Contactable;
use Laraplate\ERP\Casts\InvoiceDirection;
use Laraplate\ERP\Casts\InvoiceType;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\DeliveryNote;
use Laraplate\ERP\Models\DeliveryNoteLine;
use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Models\Item;
use Laraplate\ERP\Models\Party;
use Laraplate\ERP\Models\Pivot\InvoiceLineHasDeliveryNoteLine;
use Laraplate\ERP\Models\Warehouse;

uses(RefreshDatabase::class);

function erpPivotCompany(): Company
{
    return Company::query()->create([
        'slug' => 'pivot-co-' . uniqid(),
        'name' => 'Pivot Co',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);
}

it('hydrates invoice delivery note line links with the ERP pivot model', function (): void {
    $company = erpPivotCompany();
    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Pivot Item',
        'sku' => 'PIVOT-' . uniqid(),
        'uom' => 'pcs',
        'costing_method' => 'fifo',
    ]);
    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'Pivot Warehouse',
        'code' => 'PIV-' . uniqid(),
    ]);
    $delivery_note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'reference' => 'PIVOT-DDT',
    ]);
    $delivery_note_line = DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $delivery_note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => '5.0000',
    ]);
    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);
    $invoice_line = $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Pivot Item',
        'quantity' => '2.5000',
        'unit_price' => '10.0000',
    ]);

    $invoice_line->delivery_note_lines()->attach($delivery_note_line->id, ['quantity' => '2.5000']);

    $linked_delivery_note_line = $invoice_line->delivery_note_lines()->firstOrFail();

    expect($linked_delivery_note_line->pivot)->toBeInstanceOf(InvoiceLineHasDeliveryNoteLine::class)
        ->and($linked_delivery_note_line->pivot->getTable())->toBe(ERPTables::InvoiceLineDeliveryNoteLine->value)
        ->and((string) $linked_delivery_note_line->pivot->quantity)->toBe('2.5000')
        ->and($linked_delivery_note_line->pivot->created_at)->not->toBeNull()
        ->and($linked_delivery_note_line->pivot->updated_at)->not->toBeNull();
});

it('exposes the counterparty contacts through the party with the CRM contactable pivot model', function (): void {
    $company = erpPivotCompany();
    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Pivot Party',
        'is_customer' => true,
    ]);
    $contact = Contact::query()->forceCreate([
        'name' => 'Pivot Contact',
        'email' => 'pivot@example.test',
    ]);

    $party->contacts()->attach($contact->id);

    $linked_contact = $party->contacts()->firstOrFail();

    $contactable = (new Contactable)->setConnection($party->getConnection()->getName());

    expect($contactable->getConnection()->table($contactable->getTable())->count())->toBe(1)
        ->and($linked_contact->pivot)->toBeInstanceOf(Contactable::class)
        ->and($linked_contact->pivot->getTable())->toBe(CRMTables::Contactables->value);
});

it('eager loads the counterparty contacts of the parties', function (): void {
    $company = erpPivotCompany();
    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Eager Party',
        'is_customer' => true,
    ]);
    $contact = Contact::query()->forceCreate([
        'name' => 'Eager Contact',
        'email' => 'eager@example.test',
    ]);
    $party->contacts()->attach($contact->id);

    $loaded_party = Party::query()->with('contacts')->findOrFail($party->id);

    expect($loaded_party->contacts->pluck('id')->all())->toBe([$contact->id]);
});
