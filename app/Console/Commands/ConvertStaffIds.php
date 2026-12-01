<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Renumbers ALL staff (teacher / receptionist / accountant / librarian, incl. soft-deleted) to the digits-only
// Staff ID: role digit + 4-digit serial (10001, 20001, 30001, 40001), the same format as User::nextStaffId().
// users.username AND every staff profile ID column of that user change together. Order: role digit, then users.id.
// Role of a user = first role of the user if it is a staff role that has a profile, else the first profile found.
// Staff-role users without any profile (seeder users) are listed and not touched.
class ConvertStaffIds extends Command
{
    protected $signature = 'staff:convert-ids
        {--dry-run : Print the table only, save nothing}';

    protected $description = 'Renumber all staff to digits-only Staff IDs (role digit + 4-digit serial) and update the staff login username.';

    // role => [profile table, profile ID column]
    private const PROFILES = [
        'teacher'      => ['teachers', 'teacher_id'],
        'receptionist' => ['receptionists', 'receptionist_id'],
        'accountant'   => ['accountants', 'accountant_id'],
        'librarian'    => ['librarians', 'librarian_id'],
    ];

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        // user ids per profile table (DB::table sees soft-deleted rows too)
        $profileUsers = [];
        foreach (self::PROFILES as $role => [$table, $col]) {
            $profileUsers[$role] = DB::table($table)->pluck('user_id')->all();
        }
        $allStaffUserIds = array_values(array_unique(array_merge(...array_values($profileUsers))));

        $users = User::withTrashed()->with('roles')->whereIn('id', $allStaffUserIds)->orderBy('id')->get(['id', 'name', 'username', 'deleted_at']);

        $rows = [];
        foreach ($users as $u) {
            $role = null;
            $first = optional($u->roles->first())->name;
            if ($first && isset($profileUsers[$first]) && in_array($u->id, $profileUsers[$first])) {
                $role = $first;
            } else {
                foreach (array_keys(self::PROFILES) as $r) {
                    if (in_array($u->id, $profileUsers[$r])) {
                        $role = $r;
                        break;
                    }
                }
            }
            $rows[] = ['u' => $u, 'role' => $role];
        }

        // order: role digit, then users.id (already id-ordered)
        usort($rows, function ($a, $b) {
            $d = User::STAFF_ID_ROLE_DIGIT[$a['role']] <=> User::STAFF_ID_ROLE_DIGIT[$b['role']];
            return $d !== 0 ? $d : $a['u']->id <=> $b['u']->id;
        });

        $serials = [];
        $plan = [];
        foreach ($rows as $r) {
            $digit = User::STAFF_ID_ROLE_DIGIT[$r['role']];
            $serials[$digit] = (isset($serials[$digit]) ? $serials[$digit] : 0) + 1;
            if ($serials[$digit] > 9999) {
                $this->error("Staff ID range for {$r['role']} is full (9999). Nothing changed.");
                return self::FAILURE;
            }
            $plan[] = $r + ['new' => $digit . str_pad((string) $serials[$digit], 4, '0', STR_PAD_LEFT)];
        }
        $plan = collect($plan);
        $changing = $plan->filter(fn ($r) => $r['u']->username !== $r['new'])->values();

        // a new ID must not be the username of a NON-staff user or any roll no (users.username is unique)
        $clash = DB::table('users')
            ->whereIn('username', $plan->pluck('new')->all())
            ->whereNotIn('id', $allStaffUserIds)
            ->pluck('username')->all();
        $rollClash = DB::table('enrollments')->whereIn('roll_no', $plan->pluck('new')->all())->pluck('roll_no')->unique()->all();
        if ($clash || $rollClash) {
            $this->error('These new IDs are already a username / roll no: ' . implode(', ', array_merge($clash, $rollClash)) . '. Nothing changed.');
            return self::FAILURE;
        }

        // staff-role users with no profile: listed, not touched
        $noProfile = User::withTrashed()->role(array_keys(self::PROFILES))->whereNotIn('id', $allStaffUserIds)->pluck('username', 'email')->all();
        foreach ($noProfile as $email => $username) {
            $this->warn("Skipped (staff role but no profile): {$email} ({$username})");
        }

        $this->info("Staff with a profile: {$plan->count()} (incl. soft-deleted) | to change: {$changing->count()}" . ($dry ? ' | DRY RUN (nothing saved)' : ''));
        if ($changing->isEmpty()) {
            $this->info('Nothing to convert.');
            return self::SUCCESS;
        }

        $table = [];
        foreach ($changing as $r) {
            $table[] = [trim($r['u']->name) . ($r['u']->deleted_at ? ' (deleted)' : ''), $r['role'], $r['u']->username . ' -> ' . $r['new']];
        }
        $this->table(['Staff', 'Role', 'Old ID -> New'], $table);

        if ($dry) {
            $this->info('Dry run finished, nothing saved.');
            return self::SUCCESS;
        }

        if (!$this->confirm('Renumber these staff IDs (and staff login usernames) now?')) {
            $this->warn('Cancelled, nothing saved.');
            return self::SUCCESS;
        }

        try {
            DB::transaction(function () use ($changing, $profileUsers) {
                // phase 1: temporary values, so a new ID that equals another staff member's old ID cannot hit the unique keys
                foreach ($changing as $r) {
                    $tmp = 'TMP-STF-' . $r['u']->id;
                    DB::table('users')->where('id', $r['u']->id)->update(['username' => $tmp]);
                    foreach (self::PROFILES as $role => [$tbl, $col]) {
                        if (in_array($r['u']->id, $profileUsers[$role])) {
                            DB::table($tbl)->where('user_id', $r['u']->id)->update([$col => $tmp]);
                        }
                    }
                }
                // phase 2: final values
                foreach ($changing as $r) {
                    DB::table('users')->where('id', $r['u']->id)->update(['username' => $r['new']]);
                    foreach (self::PROFILES as $role => [$tbl, $col]) {
                        if (in_array($r['u']->id, $profileUsers[$role])) {
                            DB::table($tbl)->where('user_id', $r['u']->id)->update([$col => $r['new']]);
                        }
                    }
                }
            });
        } catch (\Exception $e) {
            $this->error($e->getMessage() . ' Nothing was saved.');
            return self::FAILURE;
        }

        $this->info('Done: ' . $changing->count() . ' staff IDs converted. New staff will continue after the last number of their role.');

        return self::SUCCESS;
    }
}
