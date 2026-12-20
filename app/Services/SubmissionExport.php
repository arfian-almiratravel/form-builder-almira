<?php

namespace App\Services;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * Single-sheet Laravel Excel export for submissions.
 */
final class SubmissionExport implements FromArray, WithCustomValueBinder, WithEvents, WithHeadings
{
    /**
     * @param  list<string>  $headings
     * @param  list<list<int|string>>  $rows
     * @param  array<int, list<int>>  $currencyCells  Excel row number => 0-based column indexes
     */
    public function __construct(
        private readonly array $headings,
        private readonly array $rows,
        private readonly array $currencyCells,
        private readonly string $currencyFormat,
    ) {}

    /**
     * @return list<list<int|string>>
     */
    public function array(): array
    {
        return $this->rows;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return $this->headings;
    }

    /**
     * Explicitly bind ints as numeric and strings as text so no cell value is
     * interpreted as a formula by spreadsheet applications.
     */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_int($value) || is_float($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);

            return true;
        }

        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        $cell->setValueExplicit(null, DataType::TYPE_NULL);

        return true;
    }

    /**
     * @return array<string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();

                foreach ($this->currencyCells as $rowNumber => $columns) {
                    foreach ($columns as $columnIndex) {
                        $coordinate = Coordinate::stringFromColumnIndex($columnIndex + 1).$rowNumber;
                        $sheet->getStyle($coordinate)
                            ->getNumberFormat()
                            ->setFormatCode($this->currencyFormat);
                    }
                }
            },
        ];
    }
}
