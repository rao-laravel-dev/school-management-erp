<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// T358 R1: generic "Instructions" sheet. $rows = plain array of rows; a row whose first cell starts with
// "##" is a section heading (bold, "##" removed). Reusable for the staff roles later.
class ImportInstructionsSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function __construct(protected array $rows, protected string $title = 'Instructions')
    {
    }

    public function title(): string
    {
        return $this->title;
    }

    public function array(): array
    {
        return array_map(function ($r) {
            if (isset($r[0]) && is_string($r[0]) && strpos($r[0], '##') === 0) {
                $r[0] = trim(substr($r[0], 2));
            }
            return $r;
        }, $this->rows);
    }

    public function styles(Worksheet $sheet)
    {
        $styles = [];
        foreach ($this->rows as $i => $r) {
            if (isset($r[0]) && is_string($r[0]) && strpos($r[0], '##') === 0) {
                $styles[$i + 1] = ['font' => ['bold' => true, 'size' => 12]];
            }
        }
        return $styles;
    }

    public function columnWidths(): array
    {
        return ['A' => 26, 'B' => 14, 'C' => 80];
    }
}
