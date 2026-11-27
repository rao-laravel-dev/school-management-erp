<?php

namespace App\Console\Commands;

use App\Models\AcademicYear;
use App\Models\SiteSetting;
use App\Models\Student;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Renumbers ALL students (incl. School Left and soft-deleted) to the admission form format {prefix}-{year}-{0001}
// (prefix = site_settings.admission_prefix, year = start year of the active session, exactly as
// StudentController::buildAdmissionSequence builds it). Order: admission_date, then id. students.admission_no AND the
// student's users.username (the student login) change together. The admission form continues after the last number.
// Parent usernames (CNIC) are not touched.
class ConvertStudentAdmissionNumbers extends Command
{
    protected $signature = 'students:convert-admission-numbers
        {--dry-run : Print the table only, save nothing}
        {--with-certificates : Also replace the old number inside the text of that student\'s issued certificates (default: certificates stay as issued)}';

    protected $description = 'Renumber all students to the admission form format (prefix-year-0001) and update the student login username.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $withCerts = (bool) $this->option('with-certificates');

        $year = AcademicYear::where('is_current', 1)->first();
        if (!$year) {
            $this->error('No active academic year (is_current = 1).');
            return self::FAILURE;
        }

        // same prefix / year part as StudentController::buildAdmissionSequence()
        $prefix = optional(SiteSetting::first())->admission_prefix ?? 'SCH';
        $yearPart = explode('-', trim($year->name))[0];

        $students = Student::withTrashed()
            ->orderByRaw('admission_date IS NULL')
            ->orderBy('admission_date')
            ->orderBy('id')
            ->get(['id', 'user_id', 'first_name', 'last_name', 'admission_no', 'admission_date', 'deleted_at']);

        $plan = [];
        foreach ($students->values() as $i => $s) {
            $plan[] = [
                's'   => $s,
                'old' => $s->admission_no,
                'new' => $prefix . '-' . $yearPart . '-' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
            ];
        }
        $plan = collect($plan);
        $changing = $plan->filter(fn ($r) => $r['old'] !== $r['new'])->values();

        // a login name of a NON-student user must not clash with a new number (users.username is unique)
        $studentUserIds = $students->pluck('user_id')->filter()->all();
        $clash = DB::table('users')
            ->whereIn('username', $plan->pluck('new')->all())
            ->whereNotIn('id', $studentUserIds)
            ->pluck('username')->all();
        if ($clash) {
            $this->error('These new numbers are already a username of a non-student user: ' . implode(', ', $clash) . '. Nothing changed.');
            return self::FAILURE;
        }

        $this->info("Format: {$prefix}-{$yearPart}-0001 | students: {$students->count()} (incl. School Left and soft-deleted) | to change: {$changing->count()}" . ($dry ? ' | DRY RUN (nothing saved)' : ''));
        if ($changing->isEmpty()) {
            $this->info('Nothing to convert.');
            return self::SUCCESS;
        }

        if (!$dry && !$this->confirm('Renumber these admission numbers (and student login usernames) now?')) {
            $this->warn('Cancelled, nothing saved.');
            return self::SUCCESS;
        }

        $certCounts = [];
        $run = function () use ($changing, $dry, $withCerts, &$certCounts) {
            if (!$dry) {
                // phase 1: temporary values, so a new number that equals another student's old number cannot hit the unique keys
                foreach ($changing as $r) {
                    DB::table('students')->where('id', $r['s']->id)->update(['admission_no' => 'TMP-ADM-' . $r['s']->id]);
                    if ($r['s']->user_id) {
                        DB::table('users')->where('id', $r['s']->user_id)->update(['username' => 'TMP-ADM-' . $r['s']->id]);
                    }
                }
                // phase 2: final values
                foreach ($changing as $r) {
                    DB::table('students')->where('id', $r['s']->id)->update(['admission_no' => $r['new']]);
                    if ($r['s']->user_id) {
                        DB::table('users')->where('id', $r['s']->user_id)->update(['username' => $r['new']]);
                    }
                }
            }

            if ($withCerts) {
                foreach ($changing as $r) {
                    $n = 0;
                    foreach (DB::table('certificates')->where('student_id', $r['s']->id)->get(['id', 'body', 'fields']) as $c) {
                        $body = str_replace($r['old'], $r['new'], (string) $c->body);
                        $fields = $c->fields === null ? null : str_replace($r['old'], $r['new'], (string) $c->fields);
                        if ($body !== $c->body || $fields !== $c->fields) {
                            $n++;
                            if (!$dry) {
                                DB::table('certificates')->where('id', $c->id)->update(['body' => $body, 'fields' => $fields]);
                            }
                        }
                    }
                    $certCounts[$r['s']->id] = $n;
                }
            }
        };

        try {
            if ($dry) {
                $run();
            } else {
                DB::transaction($run); // any error rolls everything back
            }
        } catch (\Exception $e) {
            $this->error($e->getMessage() . ($dry ? '' : ' Nothing was saved.'));
            return self::FAILURE;
        }

        $headers = ['Student', 'Old admission no -> New'];
        if ($withCerts) {
            $headers[] = 'Certificates updated';
        }
        $table = [];
        foreach ($changing as $r) {
            $row = [
                trim($r['s']->first_name . ' ' . $r['s']->last_name) . ($r['s']->deleted_at ? ' (deleted)' : ''),
                $r['old'] . ' -> ' . $r['new'],
            ];
            if ($withCerts) {
                $row[] = isset($certCounts[$r['s']->id]) ? $certCounts[$r['s']->id] : 0;
            }
            $table[] = $row;
        }
        $this->table($headers, $table);

        $next = $prefix . '-' . $yearPart . '-' . str_pad((string) ($plan->count() + 1), 4, '0', STR_PAD_LEFT);
        $this->info(($dry ? 'Dry run finished, nothing saved.' : 'Done: ' . $changing->count() . ' admission numbers converted.') . " The admission form will continue with {$next}.");

        return self::SUCCESS;
    }
}
