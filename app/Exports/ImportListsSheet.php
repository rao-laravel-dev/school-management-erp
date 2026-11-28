<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// T362: hidden "Lists" sheet of an import template. One column per list (row 1 = key, rows 2.. = values);
// the dropdowns of the data sheet point at these ranges. The import reads only the first sheet, so this sheet is never imported.
class ImportListsSheet implements FromArray, WithTitle, WithEvents
{
    /** @param array $lists key => [values...] */
    public function __construct(protected array $lists, protected string $title = 'Lists')
    {
    }

    public function title(): string
    {
        return $this->title;
    }

    public function array(): array
    {
        $max  = 0;
        foreach ($this->lists as $values) {
            $max = max($max, count($values));
        }
        $rows = [array_keys($this->lists)];
        for ($i = 0; $i < $max; $i++) {
            $row = [];
            foreach ($this->lists as $values) {
                $row[] = isset($values[$i]) ? $values[$i] : '';
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /** Range formula of one list, e.g. Lists!$C$2:$C$9 (null = list is empty, no dropdown). */
    public function range(string $key): ?string
    {
        $idx = array_search($key, array_keys($this->lists), true);
        if ($idx === false || !count($this->lists[$key])) {
            return null;
        }
        $col = Coordinate::stringFromColumnIndex($idx + 1);
        return $this->title . '!$' . $col . '$2:$' . $col . '$' . (count($this->lists[$key]) + 1);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $event->sheet->getDelegate()->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
            },
        ];
    }
}
