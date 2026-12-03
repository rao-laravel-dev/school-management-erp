<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Accountant;
use App\Models\ClassTimetable;
use App\Models\Enrollment;
use App\Models\Librarian;
use App\Models\Receptionist;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Carbon\Carbon;

/**
 * Dashboard birthdays card (admin, receptionist, teacher, accountant, librarian dashboards).
 * Shows today's birthdays, or the next 7 days when nobody has one today. Day + month only: the year / age never leaves this class.
 * Staff list = access-dashboard-birthdays, student list = access-dashboard-birthdays-students (admin, superadmin, receptionist =
 * whole school; teacher = own class teacher sections + timetable sections; any other role = no students).
 */
class DashboardBirthdaysService
{
    public const WINDOW_DAYS = 7;

    // Person card colour: tone 1..6 (css dashboard-birthdays-tone-N in app.css) picked by id
    private const TONES = 6;

    // Staff role => [profile model, label]. A new staff role needs one entry here.
    private const STAFF = [
        'teacher'      => [Teacher::class, 'Teacher'],
        'receptionist' => [Receptionist::class, 'Receptionist'],
        'accountant'   => [Accountant::class, 'Accountant'],
        'librarian'    => [Librarian::class, 'Librarian'],
    ];

    // Shape: ['show_students', 'show_staff', 'mode' => 'today'|'upcoming', 'students' => [item], 'staff' => [item]]
    // item: name, initials, tone (1-6), photo_url (null = no photo), meta, day_month, badge, is_today
    public function forUser(User $user): array
    {
        $out = ['show_students' => false, 'show_staff' => false, 'mode' => 'today', 'students' => [], 'staff' => []];

        if (!$user->can('access-dashboard-birthdays')) {
            return $out;
        }

        $out['show_staff'] = true;
        $out['show_students'] = $user->can('access-dashboard-birthdays-students');

        [$keys, $dates] = $this->window();

        $staff = $this->staffRows($keys, $dates);
        $students = $out['show_students'] ? $this->studentRows($user, $keys, $dates) : [];

        // Kisi ko bhi aaj birthday ho to sirf aaj wale, warna agle 7 din
        $anyToday = false;
        foreach (array_merge($staff, $students) as $it) {
            if ($it['offset'] === 0) {
                $anyToday = true;
                break;
            }
        }
        $out['mode'] = $anyToday ? 'today' : 'upcoming';

        $keep = fn($it) => $anyToday ? $it['offset'] === 0 : $it['offset'] > 0;
        $out['staff'] = $this->sorted(array_filter($staff, $keep));
        $out['students'] = $this->sorted(array_filter($students, $keep));

        return $out;
    }
    // End Method

    // Aaj se agle 7 din: 'm-d' => offset. Non-leap year mein 28 Feb ke din 29 Feb wale bhi shamil. Saal ka rollover 'm-d' se khud theek.
    private function window(): array
    {
        $keys = [];
        $dates = [];
        $today = now()->startOfDay();
        for ($i = 0; $i <= self::WINDOW_DAYS; $i++) {
            $d = $today->copy()->addDays($i);
            $keys[$d->format('m-d')] = $i;
            if ($d->format('m-d') === '02-28' && !$d->isLeapYear()) {
                $keys['02-29'] = $i;
            }
            $dates[$i] = $d;
        }

        return [$keys, $dates];
    }

    private function staffRows(array $keys, array $dates): array
    {
        $marks = implode(',', array_fill(0, count($keys), '?'));
        $items = [];

        foreach (self::STAFF as $role => [$class, $label]) {
            // Active user + profile soft-deleted nahi (admin dashboard ke staff cards wali rule)
            $rows = $class::query()
                ->select(['id', 'user_id', 'first_name', 'last_name', 'photo', 'dob'])
                ->whereNotNull('dob')
                ->whereRaw("DATE_FORMAT(dob, '%m-%d') IN ($marks)", array_keys($keys))
                ->whereHas('user', fn($q) => $q->where('status', 1)->role($role))
                ->get();

            foreach ($rows as $r) {
                $uid = 'u' . $r->user_id;
                if (isset($items[$uid])) {
                    // Do roles wala user ek hi baar, meta mein dono role
                    $items[$uid]['meta'] .= ', ' . $label;
                    continue;
                }
                $items[$uid] = $this->item($r, $r->dob, $label, $keys, $dates);
            }
        }

        return array_values($items);
    }

    private function studentRows(User $user, array $keys, array $dates): array
    {
        $sessionId = AcademicYear::where('is_current', 1)->value('id');
        if (!$sessionId) {
            return [];
        }

        $pairs = null; // null = poora school
        if ($user->hasAnyRole(['superadmin', 'admin', 'receptionist'])) {
            $pairs = null;
        } elseif ($user->hasRole('teacher')) {
            $pairs = $this->teacherPairs($user, $sessionId);
            if (!$pairs) {
                return [];
            }
        } else {
            return [];
        }

        $marks = implode(',', array_fill(0, count($keys), '?'));
        $query = Enrollment::query()
            ->where('academic_year_id', $sessionId)->where('enroll_status', 1)
            ->whereHas('student', function ($q) use ($marks, $keys) {
                $q->where('status', Student::STATUS_ACTIVE)
                    ->whereNotNull('date_of_birth')
                    ->whereRaw("DATE_FORMAT(date_of_birth, '%m-%d') IN ($marks)", array_keys($keys))
                    ->whereHas('user', fn($u) => $u->where('status', 1));
            });

        if ($pairs !== null) {
            $query->where(function ($w) use ($pairs) {
                foreach ($pairs as [$classId, $sectionId]) {
                    $w->orWhere(fn($x) => $x->where('class_id', $classId)->where('section_id', $sectionId));
                }
            });
        }

        $items = [];
        foreach ($query->with(['student', 'schoolClass', 'section'])->get() as $en) {
            if (!$en->student || isset($items[$en->student_id])) {
                continue;
            }
            $meta = trim(($en->schoolClass ? $en->schoolClass->name : '') . ($en->section ? ' - ' . $en->section->name : ''));
            $items[$en->student_id] = $this->item($en->student, $en->student->date_of_birth, $meta, $keys, $dates);
        }

        return array_values($items);
    }

    // Teacher ki class teacher sections (teacher_assignments) + timetable sections (class_timetables), teacher_id = teachers.id
    private function teacherPairs(User $user, $sessionId): array
    {
        $teacher = $user->teacher;
        if (!$teacher) {
            return [];
        }

        $pairs = [];
        $assigned = TeacherAssignment::where('academic_year_id', $sessionId)->where('teacher_id', $teacher->id)
            ->get(['class_id', 'section_id']);
        foreach ($assigned as $a) {
            $pairs[$a->class_id . '-' . $a->section_id] = [(int) $a->class_id, (int) $a->section_id];
        }

        $timetable = ClassTimetable::where('academic_year_id', $sessionId)->where('teacher_id', $teacher->id)
            ->whereNotNull('school_class_id')->whereNotNull('section_id')
            ->select('school_class_id', 'section_id')->distinct()->get();
        foreach ($timetable as $t) {
            $pairs[$t->school_class_id . '-' . $t->section_id] = [(int) $t->school_class_id, (int) $t->section_id];
        }

        return array_values($pairs);
    }

    private function item($model, $dob, string $meta, array $keys, array $dates): array
    {
        $offset = $keys[Carbon::parse($dob)->format('m-d')];
        $url = $model->photo_url;
        // Accessors no photo par no_image.jpg dete hain: tab initials avatar dikhana hai
        $hasPhoto = $url && basename((string) parse_url($url, PHP_URL_PATH)) !== 'no_image.jpg';

        return [
            'name'         => trim($model->first_name . ' ' . $model->last_name),
            'initials'     => mb_strtoupper(mb_substr(trim((string) $model->first_name), 0, 1) . mb_substr(trim((string) $model->last_name), 0, 1)),
            'tone'         => ($model->id % self::TONES) + 1,
            'photo_url'    => $hasPhoto ? $url : null,
            'meta'         => $meta,
            'day_month'    => $dates[$offset]->format('d M'),
            'badge'        => $offset === 0 ? 'Today' : ($offset === 1 ? 'Tomorrow' : 'In ' . $offset . ' days'),
            'is_today'     => $offset === 0,
            'offset'       => $offset,
        ];
    }

    // Window order, phir naam
    private function sorted(array $items): array
    {
        $items = array_values($items);
        usort($items, fn($a, $b) => [$a['offset'], mb_strtolower($a['name'])] <=> [$b['offset'], mb_strtolower($b['name'])]);

        return $items;
    }
}
