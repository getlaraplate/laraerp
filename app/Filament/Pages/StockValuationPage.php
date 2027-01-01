<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Laraplate\Core\Casts\ActionEnum;
use Laraplate\Core\Filament\Support\PanelAbilities;
use Laraplate\Core\Filament\Utils\HasPageForm;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\StockLevel;
use Laraplate\ERP\Models\Warehouse;
use Laraplate\ERP\Services\Reporting\OperationalReportCsvExporter;
use Laraplate\ERP\Services\Reporting\StockValuationService;
use Override;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

final class StockValuationPage extends Page
{
    use HasPageForm;

    public ?array $data = [];

    /**
     * @var array<string, mixed>
     */
    public array $report_data = [];

    public int $report_page = 1;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartPie;

    #[Override]
    protected static string|UnitEnum|null $navigationGroup = 'erp.navigation.inventory';

    #[Override]
    protected static ?int $navigationSort = 40;

    #[Override]
    protected static ?string $slug = 'stock-valuation';

    #[Override]
    protected string $view = 'erp::filament.pages.stock-valuation';

    #[Override]
    public static function canAccess(): bool
    {
        return PanelAbilities::may(ActionEnum::Select, StockLevel::class);
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('erp.pages.stockValuation');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Select::make('company_id')
                    ->options(Company::query()->pluck('name', 'id')->all())
                    ->live()
                    ->required(),
                Select::make('warehouse_id')
                    ->options(fn (): array => $this->warehouseOptions())
                    ->searchable()
                    ->nullable(),
            ]);
    }

    public function generate(): void
    {
        $this->report_page = 1;
        $this->loadReportPage();
    }

    public function nextReportPage(): void
    {
        $this->report_page = min($this->report_page + 1, max(1, (int) ($this->report_data['last_page'] ?? 1)));
        $this->loadReportPage();
    }

    public function previousReportPage(): void
    {
        $this->report_page = max(1, $this->report_page - 1);
        $this->loadReportPage();
    }

    public function exportCsv(): StreamedResponse
    {
        [$company_id, $filters] = $this->reportScope();

        $service = resolve(StockValuationService::class);
        $exporter = resolve(OperationalReportCsvExporter::class);

        return response()->streamDownload(
            static function () use ($service, $exporter, $company_id, $filters): void {
                $exporter->streamStockValuation($service->rows($company_id, $filters));
            },
            'stock-valuation.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    #[Override]
    public function getTitle(): string
    {
        return (string) __('erp.pages.stockValuation');
    }

    private function loadReportPage(): void
    {
        [$company_id, $filters] = $this->reportScope();

        $this->report_data = resolve(StockValuationService::class)->paginate($company_id, $filters, $this->report_page);
    }

    /**
     * @return array{0: int, 1: array{warehouse_id: int|null}}
     */
    private function reportScope(): array
    {
        $state = $this->pageForm()->getState();

        return [
            (int) $state['company_id'],
            [
                'warehouse_id' => isset($state['warehouse_id']) && $state['warehouse_id'] !== null
                    ? (int) $state['warehouse_id']
                    : null,
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function warehouseOptions(): array
    {
        $company_id = (int) ($this->data['company_id'] ?? 0);

        return Warehouse::query()
            ->when($company_id > 0, static fn (Builder $query): Builder => $query->where('company_id', $company_id))
            ->orderBy('code')
            ->get()
            ->mapWithKeys(static fn (Warehouse $warehouse): array => [
                (int) $warehouse->getKey() => sprintf('%s | %s', $warehouse->code, $warehouse->name),
            ])
            ->all();
    }
}
