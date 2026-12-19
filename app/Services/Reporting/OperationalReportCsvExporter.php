<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Reporting;

use Laraplate\Core\Services\Export\TabularCsvExporter;
use RuntimeException;

final readonly class OperationalReportCsvExporter
{
    public function __construct(
        private TabularCsvExporter $csv_exporter,
    ) {}

    /**
     * @param  array{
     *     rows: array<int, array{
     *         sku: string,
     *         item_name: string,
     *         warehouse_code: string,
     *         warehouse_name: string,
     *         quantity: string,
     *         weighted_avg_cost: string,
     *         value: string,
     *     }>,
     *     total_quantity: string,
     *     total_value: string,
     * }  $report
     */
    public function stockValuation(array $report): string
    {
        return $this->csv_exporter->export(
            columns: [
                ['key' => 'sku', 'label' => 'SKU'],
                ['key' => 'item_name', 'label' => 'Item name'],
                ['key' => 'warehouse_code', 'label' => 'Warehouse code'],
                ['key' => 'warehouse_name', 'label' => 'Warehouse name'],
                ['key' => 'quantity', 'label' => 'Quantity'],
                ['key' => 'weighted_avg_cost', 'label' => 'Weighted avg cost'],
                ['key' => 'value', 'label' => 'Value'],
            ],
            rows: $report['rows'],
        );
    }

    /**
     * Writes the stock valuation CSV to the output one row at a time, in the format of {@see stockValuation()}.
     *
     * @param  iterable<int, array{sku: string, item_name: string, warehouse_code: string, warehouse_name: string, quantity: string, weighted_avg_cost: string, value: string}>  $rows
     */
    public function streamStockValuation(iterable $rows): void
    {
        $handle = fopen('php://output', 'w');

        if ($handle === false) {
            throw new RuntimeException('Unable to open the CSV output stream.');
        }

        fputcsv($handle, ['SKU', 'Item name', 'Warehouse code', 'Warehouse name', 'Quantity', 'Weighted avg cost', 'Value'], ',', '"', '', "\n");

        foreach ($rows as $row) {
            fputcsv($handle, [
                $row['sku'],
                $row['item_name'],
                $row['warehouse_code'],
                $row['warehouse_name'],
                $row['quantity'],
                $row['weighted_avg_cost'],
                $row['value'],
            ], ',', '"', '', "\n");
        }

        fclose($handle);
    }
}
