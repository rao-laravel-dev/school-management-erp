<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// T358 R1: generic import template sheet (row 1 = headings, required ones red with *, row 2 = one example row).
// Reusable for the staff roles later.
// old: class ImportTemplateSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths, WithColumnFormatting
// T362: + WithEvents (dropdown lists = data validation on rows 2..DROPDOWN_ROWS)
class ImportTemplateSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths, WithColumnFormatting, WithEvents
{
    public const DROPDOWN_ROWS = 2000;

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
        protected string $title = 'Students',
        protected array $dropdowns = [] // T362: key => list range formula (e.g. Lists!$A$2:$A$3); keys without a range get no dropdown
    ) {
    }

    // T362: dropdown (data validation) on the data rows of each column that has a list; a wrong typed value is rejected by Excel
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $i = 1;
                foreach ($this->columns as $key => $c) {
                    if (!empty($this->dropdowns[$key])) {
                        $col = Coordinate::stringFromColumnIndex($i);
                        $v = new DataValidation(); // new object (getCell()->getDataValidation() would also attach one to the first cell, doubling the rules)
                        $v->setType(DataValidation::TYPE_LIST);
                        $v->setErrorStyle(DataValidation::STYLE_STOP);
                        $v->setAllowBlank(true);
                        $v->setShowDropDown(true); // PhpSpreadsheet writes this inverted: true = arrow shown (XML showDropDown=0)
                        $v->setShowErrorMessage(true);
                        $v->setErrorTitle('Invalid value');
                        $v->setError('Pick a value from the dropdown list.');
                        $v->setFormula1($this->dropdowns[$key]);
                        $sheet->setDataValidation($col . '2:' . $col . self::DROPDOWN_ROWS, $v);
                    }
                    $i++;
                }
            },
        ];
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
