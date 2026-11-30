<?php

namespace App\Imports;

use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

// T358 R2: generic per-row import (students now, staff roles later). ValidatedImport (Classes, all-or-nothing) is untouched.
// Flow: every row is prepared + validated (rules + rowChecks + in-file duplicates). checkOnly = stop there (nothing saved).
// Otherwise each valid row is saved in its own transaction; a row that throws is rolled back completely, written to
// laravel.log with report() and listed as failed with the reason (the only try/catch, so one bad row cannot stop the others).
abstract class PerRowImport implements ToCollection, WithHeadingRow, WithMultipleSheets
{
    protected bool $checkOnly;

    protected array $results = [];   // [row, name, status (ok|imported|failed), message]
    protected array $failed = [];    // prepared row values + 'errors' (for the "failed rows" download)
    protected int $checked = 0;
    protected int $imported = 0;
    protected int $headingRow = 1;
    protected ?string $fatal = null; // whole-file problem (no data, missing columns, no academic year ...)

    protected bool $allOrNothing = false; // T358 R4: any failed row = nothing saved
    protected bool $blocked = false;      // T358 R4: all-or-nothing stopped the import

    // old: __construct(bool $checkOnly = false)
    public function __construct(bool $checkOnly = false, bool $allOrNothing = false)
    {
        $this->checkOnly = $checkOnly;
        $this->allOrNothing = $allOrNothing;
    }

    // A re-used export has the school header block above the headings: the heading row is found by the caller (detectHeadingRow)
    public function headingRow(): int
    {
        return $this->headingRow;
    }

    public function setHeadingRow(int $row): void
    {
        $this->headingRow = max(1, $row);
    }

    /** Row number (1-10) of the first sheet whose cells contain $needle (a heading text, e.g. "First Name"); 1 when not found. */
    public static function detectHeadingRow(string $path, string $needle): int
    {
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getSheet(0);
        $max = min(10, $sheet->getHighestRow());
        for ($r = 1; $r <= $max; $r++) {
            foreach ($sheet->rangeToArray('A' . $r . ':' . $sheet->getHighestColumn() . $r, null, true, false)[0] as $cell) {
                if (\Illuminate\Support\Str::slug((string) $cell, '_') === $needle) {
                    return $r;
                }
            }
        }
        return 1;
    }

    // Only the FIRST sheet is read. Without this the template's "Instructions" sheet was imported as a second data sheet
    // (its first row became the headings, so "Columns missing" was reported even though the Students sheet was fine).
    public function sheets(): array
    {
        return [0 => $this];
    }

    /** Normalise one raw row (trim, formats, defaults). */
    abstract protected function prepare(array $row): array;

    /** Laravel validation rules for a prepared row. */
    abstract protected function rules(): array;

    /** Save one valid row (runs inside DB::transaction). Returns a short message for the report. */
    abstract protected function persist(array $row): string;

    /** Name shown in the report. */
    abstract protected function label(array $row): string;

    /** Column keys that must exist in the heading row. */
    abstract protected function requiredColumns(): array;

    protected function attributes(): array
    {
        return [];
    }

    /** Heading slug (as read from the file) => column key, only where they differ (e.g. "Guardian *" is read as "guardian"). */
    protected function headingAliases(): array
    {
        return [];
    }

    /** Whole-file check before any row (return an error text to stop). */
    protected function beforeRows(): ?string
    {
        return null;
    }

    /** DB lookups + in-file duplicate checks for one prepared row. Returns a list of error texts. */
    protected function rowChecks(array $row, int $rowNo): array
    {
        return [];
    }

    /** Called for a row that passed everything (to remember it for in-file duplicate checks). */
    protected function accept(array $row, int $rowNo): void
    {
    }

    public function collection(Collection $rows)
    {
        $aliases = $this->headingAliases();
        $rows = $rows->map(function ($r) use ($aliases) {
            $r = $r instanceof Collection ? $r->toArray() : (array) $r;
            foreach ($aliases as $from => $to) {
                if (array_key_exists($from, $r) && !array_key_exists($to, $r)) {
                    $r[$to] = $r[$from];
                    unset($r[$from]);
                }
            }
            // Placeholders typed in empty cells ("-", "N/A" ...) count as empty, so they do not fail format rules
            // (e.g. CNIC / email); a required column then gets the normal "is required" message.
            foreach ($r as $k => $v) {
                if (is_string($v) && in_array(strtolower(trim($v)), ['-', '--', 'n/a', 'na', 'nil', 'none'], true)) {
                    $r[$k] = '';
                }
            }
            return $r;
        });

        $hasData = fn($r) => collect($r)->filter(fn($v) => trim((string) $v) !== '')->isNotEmpty();
        if ($rows->filter($hasData)->isEmpty()) {
            $this->fatal = 'The uploaded file has no data rows.';
            return;
        }

        $missing = array_values(array_diff($this->requiredColumns(), array_keys($rows->first())));
        if ($missing) {
            $this->fatal = 'Columns missing in the file: ' . implode(', ', $missing) . '. Please use the sample template (do not rename the headings).';
            return;
        }

        if ($error = $this->beforeRows()) {
            $this->fatal = $error;
            return;
        }

        $valid = [];
        foreach ($rows as $i => $raw) {
            if (!$hasData($raw)) {
                continue;
            }
            // old: $rowNo = $i + 2; (wrong when the heading row is not row 1, e.g. a re-used export with the school header block)
            $rowNo = $i + $this->headingRow + 1; // +1 for 0-index; rows start after the heading row
            $this->checked++;

            $row = $this->prepare($raw);
            $validator = Validator::make($row, $this->rules(), [], $this->attributes());
            $errors = $validator->errors()->all();
            $errors = array_merge($errors, $this->rowChecks($row, $rowNo));

            if ($errors) {
                $this->markFailed($rowNo, $row, implode('; ', $errors));
                continue;
            }

            $this->accept($row, $rowNo);
            $valid[] = [$rowNo, $row];
        }

        // T358 R4: all-or-nothing import (Check File mode is unchanged)
        if ($this->allOrNothing && !$this->checkOnly) {
            $this->saveAllOrNothing($valid);
            usort($this->results, fn($a, $b) => $a['row'] <=> $b['row']);
            return;
        }

        foreach ($valid as [$rowNo, $row]) {
            if ($this->checkOnly) {
                $this->results[] = ['row' => $rowNo, 'name' => $this->label($row), 'status' => 'ok', 'message' => 'Valid, ready to import.'];
                continue;
            }

            try {
                $message = DB::transaction(fn() => $this->persist($row));
                $this->imported++;
                $this->results[] = ['row' => $rowNo, 'name' => $this->label($row), 'status' => 'imported', 'message' => $message];
            } catch (\Throwable $e) {
                report($e);
                $text = $e instanceof QueryException ? 'Database error, nothing saved for this row (see laravel.log).' : $e->getMessage();
                $this->markFailed($rowNo, $row, $text);
            }
        }

        usort($this->results, fn($a, $b) => $a['row'] <=> $b['row']);
    }

    /**
     * T358 R4: nothing is saved when any row is invalid; otherwise every row is saved in ONE transaction,
     * so a row that throws rolls the whole file back. Other rows are reported as "skipped".
     */
    protected function saveAllOrNothing(array $valid): void
    {
        if ($this->failed) {
            $this->blocked = true;
            foreach ($valid as [$rowNo, $row]) {
                $this->results[] = ['row' => $rowNo, 'name' => $this->label($row), 'status' => 'skipped', 'message' => 'Not saved: other rows have errors.'];
            }
            return;
        }

        $saved = [];
        $current = null;
        try {
            DB::transaction(function () use ($valid, &$saved, &$current) {
                foreach ($valid as [$rowNo, $row]) {
                    $current = [$rowNo, $row];
                    $saved[] = [$rowNo, $row, $this->persist($row)];
                }
            });
        } catch (\Throwable $e) {
            report($e);
            $this->blocked = true;
            $text = $e instanceof QueryException ? 'Database error, nothing saved (see laravel.log).' : $e->getMessage();
            foreach ($valid as [$rowNo, $row]) {
                if ($current && $rowNo === $current[0]) {
                    $this->markFailed($rowNo, $row, $text);
                } else {
                    $this->results[] = ['row' => $rowNo, 'name' => $this->label($row), 'status' => 'skipped', 'message' => 'Rolled back: another row failed.'];
                }
            }
            return;
        }

        foreach ($saved as [$rowNo, $row, $message]) {
            $this->imported++;
            $this->results[] = ['row' => $rowNo, 'name' => $this->label($row), 'status' => 'imported', 'message' => $message];
        }
    }

    public function isBlocked(): bool
    {
        return $this->blocked;
    }

    protected function markFailed(int $rowNo, array $row, string $message): void
    {
        $this->results[] = ['row' => $rowNo, 'name' => $this->label($row), 'status' => 'failed', 'message' => $message];
        $this->failed[] = $row + ['errors' => $message];
    }

    public function getFatal(): ?string
    {
        return $this->fatal;
    }

    public function getResults(): array
    {
        return $this->results;
    }

    public function getFailedRows(): array
    {
        return $this->failed;
    }

    public function getChecked(): int
    {
        return $this->checked;
    }

    public function getImportedCount(): int
    {
        return $this->imported;
    }

    public function getFailedCount(): int
    {
        return count($this->failed);
    }

    public function isCheckOnly(): bool
    {
        return $this->checkOnly;
    }
}
