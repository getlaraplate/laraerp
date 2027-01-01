<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Pages;

use BackedEnum;
use DateTimeImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Laraplate\Core\Casts\ActionEnum;
use Laraplate\Core\Filament\Support\PanelAbilities;
use Laraplate\Core\Filament\Utils\HasPageForm;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\JournalEntry;
use Laraplate\ERP\Services\Reporting\FinancialReportCsvExporter;
use Laraplate\ERP\Services\Reporting\IncomeStatementService;
use Override;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

final class IncomeStatementPage extends Page
{
    use HasPageForm;

    public ?array $data = [];

    /**
     * @var array<string, mixed>
     */
    public array $report_data = [];

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.accounting';

    #[Override]
    protected static ?int $navigationSort = 50;

    #[Override]
    protected string $view = 'erp::filament.pages.income-statement';

    #[Override]
    public static function canAccess(): bool
    {
        return PanelAbilities::may(ActionEnum::Select, JournalEntry::class);
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('erp.pages.incomeStatement');
    }

    public function mount(): void
    {
        $this->pageForm()->fill([
            'from_date' => now()->startOfYear()->format('Y-m-d'),
            'to_date' => now()->format('Y-m-d'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Select::make('company_id')
                    ->options(Company::query()->pluck('name', 'id')->all())
                    ->required(),
                DatePicker::make('from_date')
                    ->required(),
                DatePicker::make('to_date')
                    ->required(),
            ]);
    }

    public function generate(): void
    {
        $state = $this->pageForm()->getState();

        $service = resolve(IncomeStatementService::class);

        $this->report_data = $service->generate(
            (int) $state['company_id'],
            new DateTimeImmutable($state['from_date']),
            new DateTimeImmutable($state['to_date']),
        );
    }

    public function exportCsv(): StreamedResponse
    {
        if ($this->report_data === []) {
            $this->generate();
        }

        $csv = resolve(FinancialReportCsvExporter::class)->incomeStatement($this->report_data);

        return response()->streamDownload(
            static function () use ($csv): void {
                echo $csv;
            },
            'income-statement.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    #[Override]
    public function getTitle(): string
    {
        return (string) __('erp.pages.incomeStatement');
    }
}
