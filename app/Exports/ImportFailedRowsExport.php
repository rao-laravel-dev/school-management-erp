<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// T358 R2: the rows that did not go in, same columns as the template + a last "Errors" column,
// so the file can be fixed and imported again (the Errors column is ignored by the import). Reusable for staff.
class ImportFailedRowsExport implements FromArray, WithHeadings, WithStyles, WithColumnWidths, WithColumnFormatting
{
    /**
     * @param array $columns key => [heading, required, note, width]
     * @param array $rows    prepared row values (key => value) + 'errors'
     */
    public function __construct(protected array $columns, protected array $rows)
    {
    }

    public function headings(): array
    {
        $heads = [];
        foreach ($this->columns as $c) {
            $heads[] = $c[0] . ($c[1] ? ' *' : '');
        }
        $heads[] = 'Errors';
        return $heads;
    }

    public function array(): array
    {
        return array_map(function ($r) {
            $line = [];
            foreach (array_keys($this->columns) as $key) {
                $line[] = isset($r[$key]) ? $r[$key] : '';
            }
            $line[] = isset($r['errors']) ? $r['errors'] : '';
            return $line;
        }, $this->rows);
    }

    public function styles(Worksheet $sheet)
    {
        return [1 => ['font' => ['bold' => true]]];
    }

    public function columnWidths(): array
    {
        $out = [];
        $i = 1;
        foreach ($this->columns as $c) {
            $out[Coordinate::stringFromColumnIndex($i++)] = max($c[3], strlen($c[0]) + 4);
        }
        $out[Coordinate::stringFromColumnIndex($i)] = 70; // Errors
        return $out;
    }

    // every column as text so phone / CNIC / dates keep their form
    public function columnFormats(): array
    {
        $out = [];
        for ($i = 1; $i <= count($this->columns); $i++) {
            $out[Coordinate::stringFromColumnIndex($i)] = NumberFormat::FORMAT_TEXT;
        }
        return $out;
    }
}
