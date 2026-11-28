<?php

namespace App\Console\Commands;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// T358 R0 (rev 2): moves the CURRENT active session's rolls to YY + class code + section digit + 2-digit serial
// (e.g. 2601106 = 2026, Class 1, section A, 6th student). Previous sessions are never touched.
// A roll that already has its own class + section prefix is kept; every other roll (old 10-A-01, first version 260001, 26011104 ...) is replaced.
// Order: class (numeric_name, same as the Classes list), section name, old roll (natural). Serial counts per class + section.
class ConvertStudentRollNumbers extends Command
{
    protected $signature = 'students:convert-roll-numbers {--dry-run : Print the table only, save nothing}';

    protected $description = 'Convert the roll numbers of the current active session to YY + class code + section digit + 2-digit serial.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        $year = AcademicYear::where('is_current', 1)->first();
        if (!$year) {
            $this->error('No active academic year (is_current = 1).');
            return self::FAILURE;
        }

        // old: Enrollment::with(['student', 'schoolClass', 'section'])->where(...)->whereHas('student')->get(); (trashed students were skipped)
        // trashed students are converted too (withTrashed on the student)
        $all = Enrollment::with(['student' => fn($q) => $q->withTrashed(), 'schoolClass', 'section'])
            ->where('academic_year_id', $year->id)
            ->whereHas('student', fn($q) => $q->withTrashed())
            ->get();

        try {
            // rolls that already have their own prefix stay as they are
            $rows = $all->filter(function ($e) use ($year) {
                return !Enrollment::hasRollPrefix($e->roll_no, Enrollment::rollPrefix($year, $e->schoolClass, $e->section));
            })->sort(function ($a, $b) {
                return [
                    (int) optional($a->schoolClass)->numeric_name, (int) $a->class_id,
                    (string) optional($a->section)->name, (int) $a->section_id,
                ] <=> [
                    (int) optional($b->schoolClass)->numeric_name, (int) $b->class_id,
                    (string) optional($b->section)->name, (int) $b->section_id,
                ] ?: strnatcmp((string) $a->roll_no, (string) $b->roll_no) ?: $a->id <=> $b->id;
            })->values();
        } catch (\Exception $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $this->info("Session: {$year->name} | enrollments to convert: {$rows->count()} of {$all->count()}" . ($dry ? ' | DRY RUN (nothing saved)' : ''));
        if ($rows->isEmpty()) {
            $this->info('Nothing to convert.');
            return self::SUCCESS;
        }

        if (!$dry && !$this->confirm('Convert these roll numbers now?')) {
            $this->warn('Cancelled, nothing saved.');
            return self::SUCCESS;
        }

        $table = [];
        $run = function () use ($rows, $year, $dry, &$table) {
            $last = []; // last serial given in this run per class + section (also drives the dry run, where the DB does not change)
            foreach ($rows as $e) {
                $key = $e->class_id . '-' . $e->section_id;
                $after = isset($last[$key]) ? $last[$key] : 0;

                $new = Enrollment::nextRollNo($year, $e->schoolClass, $e->section, $after); // same rule as the admission form
                while (Enrollment::withTrashed()->where('academic_year_id', $year->id)->where('roll_no', $new)->exists()) {
                    $new = Enrollment::nextRollNo($year, $e->schoolClass, $e->section, (int) substr($new, 5));
                }
                $last[$key] = (int) substr($new, 5);

                $table[] = [
                    trim($e->student->first_name . ' ' . $e->student->last_name),
                    optional($e->schoolClass)->name . ' / ' . optional($e->section)->name,
                    $e->roll_no . ' -> ' . $new,
                ];

                if (!$dry) {
                    $e->roll_no = $new;
                    $e->save();
                }
            }
        };

        try {
            if ($dry) {
                $run();
            } else {
                DB::transaction($run); // any error (e.g. Section full) rolls everything back
            }
        } catch (\Exception $e) {
            $this->error($e->getMessage() . ($dry ? '' : ' Nothing was saved.'));
            return self::FAILURE;
        }

        $this->table(['Student', 'Class / Section', 'Old roll -> New roll'], $table);
        $this->info($dry ? 'Dry run finished, nothing saved.' : 'Done: ' . count($table) . ' roll numbers converted.');

        return self::SUCCESS;
    }
}
