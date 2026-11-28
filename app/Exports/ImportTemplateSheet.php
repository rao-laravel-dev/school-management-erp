<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// T358 R1: generic import template sheet (row 1 = headings, required ones red with *, row 2 = one example row).
// Reusable for the staff roles later.
class ImportTemplateSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths, WithColumnFormatting
{
    /**
     * @param array  $columns     key => [heading, required, note, width]
     * @param array  $example     key => example value (fake data)
     * @param array  $textKeys    keys written as text (leading 0, dates)
     * @param string $title       sheet name
     */
    public function __construct(
        protected array $columns,
        protected array $example,
        protected array $textKeys = [],
        protected string $title = 'Students'
    ) {
    }

    public function title(): string
    {
        return $this->title;
    }

    public function array(): array
    {
        $heads = [];
        $row   = [];
        foreach ($this->columns as $key => $c) {
            $heads[] = $c[0] . ($c[1] ? ' *' : '');
            $row[]   = isset($this->example[$key]) ? $this->example[$key] : '';
        }
        return [$heads, $row];
    }

    public function styles(Worksheet $sheet)
    {
        $styles = [1 => ['font' => ['bold' => true]]];
        $i = 1;
        foreach ($this->columns as $c) {
            if ($c[1]) {
                $styles[Coordinate::stringFromColumnIndex($i) . '1'] = ['font' => ['bold' => true, 'color' => ['rgb' => 'C00000']]];
            }
            $i++;
        }
        return $styles;
    }

    public function columnWidths(): array
    {
        $out = [];
        $i = 1;
        foreach ($this->columns as $c) {
            $out[Coordinate::stringFromColumnIndex($i++)] = max($c[3], strlen($c[0]) + 4);
        }
        return $out;
    }

    public function columnFormats(): array
    {
        $out = [];
        $i = 1;
        foreach ($this->columns as $key => $c) {
            if (in_array($key, $this->textKeys, true)) {
                $out[Coordinate::stringFromColumnIndex($i)] = NumberFormat::FORMAT_TEXT;
            }
            $i++;
        }
        return $out;
    }
}
