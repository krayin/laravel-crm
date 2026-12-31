<?php

namespace Webkul\DataGrid\Exports;

use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Webkul\DataGrid\DataGrid;

class DataGridExport extends DefaultValueBinder implements FromQuery, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping
{
    /**
     * Create a new instance.
     *
     * @return void
     */
    public function __construct(protected DataGrid $datagrid, protected string $format = 'csv') {}

    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value) && preg_match('/^(?:[\t\r\n]|[\x00-\x20]*[=+@-])/', $value)) {
            // CSV has no cell types, so the text marker must survive serialization.
            $text = strtolower($this->format) === 'csv' ? "'".$value : $value;
            $cell->setValueExplicit($text, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /**
     * Query.
     */
    public function query(): mixed
    {
        return $this->datagrid->getQueryBuilder();
    }

    /**
     * Headings.
     */
    public function headings(): array
    {
        return collect($this->datagrid->getColumns())
            ->filter(fn ($column) => $column->getExportable())
            ->map(fn ($column) => $column->getLabel())
            ->toArray();
    }

    /**
     * Map each row for export.
     */
    public function map(mixed $record): array
    {
        return collect($this->datagrid->getColumns())
            ->filter(fn ($column) => $column->getExportable())
            ->map(function ($column) use ($record) {
                $index = $column->getIndex();
                $value = $record->{$index};

                if (
                    in_array($index, ['emails', 'contact_numbers'])
                    && is_string($value)
                ) {
                    return $this->extractValuesFromJson($value);
                }

                return $value;
            })
            ->toArray();
    }

    /**
     * Extract 'value' fields from a JSON string.
     */
    protected function extractValuesFromJson(string $json): string
    {
        $items = json_decode($json, true);

        if (
            json_last_error() === JSON_ERROR_NONE
            && is_array($items)
        ) {
            return collect($items)->map(fn ($item) => "{$item['value']} ({$item['label']})")->implode(', ');
        }

        return $json;
    }
}
