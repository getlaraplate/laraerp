<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Laraplate\Core\Casts\ActionEnum;
use Laraplate\Core\Filament\Support\PanelAbilities;
use Laraplate\Core\Filament\Utils\HasPageForm;
use Laraplate\ERP\Casts\AccountKind;
use Laraplate\ERP\Casts\BankStatementLineStatus;
use Laraplate\ERP\Casts\PaymentDirection;
use Laraplate\ERP\Models\Account;
use Laraplate\ERP\Models\BankStatement;
use Laraplate\ERP\Models\BankStatementLine;
use Laraplate\ERP\Models\JournalEntry;
use Laraplate\ERP\Models\Payment;
use Laraplate\ERP\Services\Banking\BankReconciliationService;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Laraplate\ERP\Support\ErpConnectionContext;
use Override;
use UnitEnum;

final class BankReconciliationPage extends Page
{
    use HasPageForm;

    public ?array $data = [];

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.treasury';

    #[Override]
    protected static ?int $navigationSort = 20;

    #[Override]
    protected static ?string $slug = 'bank-reconciliation';

    #[Override]
    protected string $view = 'erp::filament.pages.bank-reconciliation';

    #[Override]
    public static function canAccess(): bool
    {
        return PanelAbilities::may(ActionEnum::Select, BankStatement::class)
            && PanelAbilities::may(ActionEnum::Select, Payment::class);
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('erp.pages.bankReconciliation');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Select::make('bank_statement_line_id')
                    ->options(fn (): array => $this->lineOptions())
                    ->searchable()
                    ->required()
                    ->live(),
                Select::make('payment_id')
                    ->options(fn (): array => $this->paymentOptions())
                    ->searchable()
                    ->live()
                    ->required(),
                TextInput::make('difference_amount')
                    ->disabled()
                    ->dehydrated(false)
                    ->formatStateUsing(fn (): string => $this->currentDifferenceAmount()),
                Select::make('expense_account_id')
                    ->options(fn (): array => $this->expenseAccountOptions())
                    ->searchable()
                    ->required(),
            ]);
    }

    public function matchSelected(): void
    {
        abort_unless($this->canReconcile(), 403);

        $state = $this->pageForm()->getState();
        $line = $this->lineSource((int) $state['bank_statement_line_id']);
        $payment = ConnectionScopedModels::for($line)
            ->query(Payment::class)
            ->whereKey((int) $state['payment_id'])->firstOrFail();

        app(BankReconciliationService::class)->matchPayment($line, $payment);

        $this->pageForm()->fill();

        Notification::make()
            ->title(__('erp.messages.bankStatementLineMatched'))
            ->success()
            ->send();
    }

    public function ignoreSelected(): void
    {
        abort_unless($this->canReconcile(), 403);

        $state = $this->pageForm()->getState();
        $line = $this->lineSource((int) $state['bank_statement_line_id']);

        app(BankReconciliationService::class)->ignore($line);

        $this->pageForm()->fill();

        Notification::make()
            ->title(__('erp.messages.bankStatementLineIgnored'))
            ->success()
            ->send();
    }

    public function matchWithDifference(): void
    {
        abort_unless($this->canPostDifference(), 403);

        $state = $this->pageForm()->getState();
        $line = $this->lineSource((int) $state['bank_statement_line_id']);
        $payment = ConnectionScopedModels::for($line)
            ->query(Payment::class)
            ->whereKey((int) $state['payment_id'])->firstOrFail();
        $expense_account_id = (int) $state['expense_account_id'];

        app(BankReconciliationService::class)->matchPaymentWithDifference($line, $payment, $expense_account_id);

        $this->pageForm()->fill();

        Notification::make()
            ->title(__('erp.messages.matchedWithDifference'))
            ->success()
            ->send();
    }

    /**
     * Who may update the lines of a statement matches and ignores them.
     */
    public function canReconcile(): bool
    {
        return PanelAbilities::may(ActionEnum::Update, BankStatementLine::class);
    }

    /**
     * A difference is also posted to the journal.
     */
    public function canPostDifference(): bool
    {
        return $this->canReconcile() && PanelAbilities::may(ActionEnum::Insert, JournalEntry::class);
    }

    public function currentDifferenceAmount(): string
    {
        $line_id = (int) ($this->data['bank_statement_line_id'] ?? 0);
        $payment_id = (int) ($this->data['payment_id'] ?? 0);

        if ($line_id === 0 || $payment_id === 0) {
            return '0.0000';
        }

        $line = $this->lineQuery()->find($line_id);

        if (! $line instanceof BankStatementLine) {
            return '0.0000';
        }

        $payment = ConnectionScopedModels::for($line)->query(Payment::class)->find($payment_id);

        if (! $payment instanceof Payment) {
            return '0.0000';
        }

        $expected_sign = $payment->direction === PaymentDirection::Inbound ? 1 : -1;
        $expected_line_amount = $expected_sign * (float) $payment->amount_doc;

        return number_format(round((float) $line->amount_doc - $expected_line_amount, 4), 4, '.', '');
    }

    public function canMatchWithDifference(): bool
    {
        $difference = $this->currentDifferenceAmount();

        return abs((float) $difference) > 0.00005
            && (int) ($this->data['bank_statement_line_id'] ?? 0) > 0
            && (int) ($this->data['payment_id'] ?? 0) > 0
            && (int) ($this->data['expense_account_id'] ?? 0) > 0;
    }

    /**
     * @param  Collection<int, BankStatementLine>|null  $lines  The lines already loaded by the caller, to load them once per render.
     * @return array<int, string>
     */
    public function unmatchedLines(?Collection $lines = null): array
    {
        return ($lines ?? $this->unmatchedLineModels())
            ->mapWithKeys(static fn (BankStatementLine $line): array => [
                (int) $line->getKey() => sprintf(
                    '%s | %s | %s %s | %s',
                    $line->booked_at->format('Y-m-d'),
                    $line->bank_statement?->bank_account?->name ?? 'Bank account',
                    $line->amount_doc,
                    $line->currency_doc,
                    $line->reference ?? $line->description ?? 'Line #' . $line->getKey(),
                ),
            ])
            ->all();
    }

    /**
     * The suggestions of every unmatched line, computed with one payments query, keyed by line id.
     *
     * @param  Collection<int, BankStatementLine>|null  $lines
     * @return array<int, array<int, string>>
     */
    public function suggestedPaymentsByLine(?Collection $lines = null): array
    {
        $suggestions = app(BankReconciliationService::class)->suggestionsFor($lines ?? $this->unmatchedLineModels());

        return array_map(
            static fn (Collection $payments): array => $payments
                ->take(5)
                ->mapWithKeys(static fn (Payment $payment): array => [
                    (int) $payment->getKey() => sprintf(
                        '%s | %s | %s %s | %s',
                        $payment->payment_date->format('Y-m-d'),
                        $payment->party?->name ?? 'Party',
                        $payment->amount_doc,
                        $payment->currency_doc,
                        $payment->reference ?? 'Payment #' . $payment->getKey(),
                    ),
                ])
                ->all(),
            $suggestions,
        );
    }

    #[Override]
    public function getTitle(): string
    {
        return (string) __('erp.pages.bankReconciliation');
    }

    /**
     * @return Collection<int, BankStatementLine>
     */
    public function unmatchedLineModels(): Collection
    {
        return $this->lineQuery()
            ->with('bank_statement.bank_account')
            ->where('status', BankStatementLineStatus::Imported->value)
            ->whereNull('matched_payment_id')
            ->orderByDesc('booked_at')
            ->limit(25)
            ->get();
    }

    /**
     * @return array<int, string>
     */
    private function lineOptions(): array
    {
        return $this->unmatchedLines();
    }

    /**
     * @return array<int, string>
     */
    private function paymentOptions(): array
    {
        $line_id = (int) ($this->data['bank_statement_line_id'] ?? 0);

        if ($line_id === 0) {
            return [];
        }

        $line = $this->lineQuery()->find($line_id);

        if (! $line instanceof BankStatementLine) {
            return [];
        }

        return ConnectionScopedModels::for($line)
            ->query(Payment::class)
            ->with('party')
            ->orderByDesc('payment_date')
            ->limit(100)
            ->get()
            ->mapWithKeys(static fn (Payment $payment): array => [
                (int) $payment->getKey() => sprintf(
                    '%s | %s | %s %s | %s',
                    $payment->payment_date->format('Y-m-d'),
                    $payment->party?->name ?? 'Party',
                    $payment->amount_doc,
                    $payment->currency_doc,
                    $payment->reference ?? 'Payment #' . $payment->getKey(),
                ),
            ])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function expenseAccountOptions(): array
    {
        $line_id = (int) ($this->data['bank_statement_line_id'] ?? 0);

        if ($line_id === 0) {
            return [];
        }

        $line = $this->lineQuery()->find($line_id);

        if (! $line instanceof BankStatementLine) {
            return [];
        }

        return ConnectionScopedModels::for($line)
            ->query(Account::class)
            ->where('company_id', $line->company_id)
            ->where('kind', AccountKind::Expense->value)
            ->where('is_active', true)
            ->orderBy('code')
            ->limit(100)
            ->get()
            ->mapWithKeys(static fn (Account $account): array => [
                (int) $account->getKey() => sprintf('%s | %s', $account->code, $account->name),
            ])
            ->all();
    }

    /**
     * @return Builder<BankStatementLine>
     */
    private function lineQuery(): Builder
    {
        return app(ErpConnectionContext::class)
            ->model(BankStatementLine::class)
            ->newQuery();
    }

    private function lineSource(int $line_id): BankStatementLine
    {
        /** @var BankStatementLine */
        return $this->lineQuery()->whereKey($line_id)->firstOrFail();
    }
}
