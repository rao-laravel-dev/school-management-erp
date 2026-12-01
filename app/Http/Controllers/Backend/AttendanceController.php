<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\QrCode;
use App\Models\SchoolClass;
use App\Models\SchoolTiming;
use App\Models\Section;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Notifications\AttendanceSummaryNotification;
use App\Services\OffDays;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class AttendanceController extends Controller
{
    public function AllAttendance(Request $request)
    {
        // Teacher ko sab classes ka index nahi: apni class ke report par bhejo (admin / receptionist / accountant ka scope null)
        if ($this->reportScope() !== null) {
            return redirect()->route('attendance.class_report', $request->query());
        }

        $date = $request->input('date', date('Y-m-d'));
        // Attendance done check (Grouped by class and section)
        $attendanceDone = Attendance::where('attendance_date', $date)
            ->select('class_id', 'section_id')
            ->groupBy('class_id', 'section_id')
            ->get()
            ->count();

        $classes = SchoolClass::with('mappedSections')->get();

        // Card: total = mapped class-sections (table rows), class ginti nahi
        $totalClasses = $classes->sum(fn($c) => $c->mappedSections->count());

        // Counts har class + section ke alag: Present = sirf 1 (Late alag L mein), 4 + remarks "Holiday" = Hol (Lv nahi)
        $sectionCounts = Attendance::where('attendance_date', $date)->toBase()
            ->selectRaw('attendances.class_id, attendances.section_id, attendances.status as st, ' . self::HOLIDAY_SQL . ' as is_holiday, COUNT(*) as c')
            ->groupBy('attendances.class_id', 'attendances.section_id', 'st', 'is_holiday')
            ->get()
            ->groupBy(fn($r) => $r->class_id . '-' . $r->section_id)
            ->map(function ($rows) {
                $c = ['P' => 0, 'A' => 0, 'L' => 0, 'H' => 0, 'Lv' => 0, 'HOL' => 0];
                foreach ($rows as $r) {
                    $key = match ((int) $r->st) {
                        1 => 'P',
                        0 => 'A',
                        2 => 'L',
                        3 => 'H',
                        default => ((int) $r->is_holiday === 1 ? 'HOL' : 'Lv'),
                    };
                    $c[$key] += (int) $r->c;
                }
                return $c;
            });

        // Marked By: us date par har class-section ki attendance kin users ne mark ki ("Name (Role)")
        $markers = Attendance::with('markedBy.roles')
            ->where('attendance_date', $date)
            ->whereNotNull('marked_by')
            ->get(['class_id', 'section_id', 'marked_by'])
            ->groupBy(fn($r) => $r->class_id . '-' . $r->section_id)
            ->map(fn($rows) => $rows->pluck('markedBy.name_with_role')->filter()->unique()->implode(', '));

        // Date purane session ki ho to View Details link us session ke saath (warna current session filter sab chhupa deta hai)
        $dateSessionId = AcademicYear::whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->orderByDesc('start_date')->value('id');
        $linkSessionId = $dateSessionId && $dateSessionId != $this->getActiveSessionId() ? $dateSessionId : null;

        return view('admin.attendance.index_attendance', compact('totalClasses', 'attendanceDone', 'classes', 'date', 'markers', 'sectionCounts', 'linkSessionId'));
    }


    public function showDetails($class_id)
    {
        // Teacher sirf apni assigned class; baqi sab ka scope null
        $scope = $this->reportScope();
        if ($scope !== null && !$scope->contains(fn($a) => $a->class_id == $class_id)) {
            abort(403);
        }

        $today = date('Y-m-d');
        $class = SchoolClass::findOrFail($class_id);
        $students = Student::where('class_id', $class_id)->with(['attendance' => function ($q) use ($today) {
            $q->where('attendance_date', $today);
        }])->get();

        return view('admin.attendance.show_attendance', compact('class', 'students'));
    }
    // End Method

    // 1. Initial page load (Dropdowns ke liye)
    public function AddAttendance()
    {
        $scope = $this->reportScope();

        if ($scope === null) {
            // Admin / superadmin ke liye sab open hai
            $classes = SchoolClass::all();
            $sections = Section::all();
            $allowedSections = null;
        } else {
            // Teacher: sirf apni class-teacher assignment(s) (active session); assignment nahi = block
            if ($scope->isEmpty()) {
                return redirect()->back()->with(['message' => 'No class is assigned to you as class teacher.', 'alert-type' => 'error']);
            }

            [$classes, $allowedSections] = $this->scopedClassData($scope);
            $sections = Section::whereIn('id', $scope->pluck('section_id')->unique())->get();
        }

        return view('admin.attendance.create_attendance', compact('classes', 'sections', 'allowedSections'));
    }

    // Teacher scope se: assigned classes + har class ke allowed section ids (view ke section dropdown ke liye)
    private function scopedClassData($scope): array
    {
        $classes = SchoolClass::whereIn('id', $scope->pluck('class_id')->unique())->get();
        $allowedSections = [];
        foreach ($scope as $a) {
            $allowedSections[$a->class_id][] = (int) $a->section_id;
        }

        return [$classes, $allowedSections];
    }

    public function markAttendance($class_id = null, $section_id = null, $date = null)
    {
        $scope = $this->reportScope();
        $allowedSections = null;
        $classes = SchoolClass::all();

        if ($scope !== null) {
            $denied = redirect()->route('attendance.create')
                ->with(['message' => 'You are not authorized to mark attendance for this class or section.', 'alert-type' => 'error']);
            if ($scope->isEmpty()) {
                return $denied;
            }
            if ($class_id !== null && !$scope->contains(fn($a) => $a->class_id == $class_id && ($section_id === null || $a->section_id == $section_id))) {
                return $denied;
            }
            [$classes, $allowedSections] = $this->scopedClassData($scope);
        }

        $data['classes'] = $classes;
        $data['allowedSections'] = $allowedSections;
        $data['selected_class'] = $class_id;
        $data['selected_section'] = $section_id;
        $data['selected_date'] = $date ?? date('Y-m-d');

        // View ka naam update kiya (create -> create_attendance)
        return view('admin.attendance.create_attendance', $data);
    }
    // Helper method to get active session ID

    // --- GetStudents Method (AJAX) ---
    public function GetStudents(Request $request)
    {
        $user = auth()->user();
        $date = $request->attendance_date ?? date('Y-m-d');

        // --- SECURITY CHECK (admin / superadmin ko sab, teacher ko sirf apni class-teacher class+section; teacher profile na ho to bhi block) ---
        if (!$this->inReportScope($this->reportScope(), $request->class_id, $request->section_id)) {
            return response()->json(['error' => 'Unauthorized Access'], 403);
        }
        // --- END SECURITY CHECK ---

        // 1. Students fetch karein with attendance for the selected date
        $students = \App\Models\Enrollment::with(['student', 'attendance' => function ($query) use ($date) {
            $query->where('attendance_date', $date);
        }])
            ->whereHas('student') // trashed student ki row nahi dikhani
            ->where('class_id', $request->class_id)
            ->where('section_id', $request->section_id)
            ->where(fn($q) => AcademicYear::whereClassSession($q)) // purane saal ki enrollment kabhi na dikhe (gap class = pichla session)
            ->where('enroll_status', 1) // sirf Active enrollment (scan attendance ki tarah)
            ->get();

        // 2. Check karein kya is class, section aur date ki attendance DB mein majood hai?
        $isMarked = \App\Models\Attendance::where('class_id', $request->class_id)
            ->where('section_id', $request->section_id)
            ->where('attendance_date', $date)
            ->exists();

        // 3. Dono cheezein JSON mein return karein
        return response()->json([
            'students' => $students,
            'is_marked' => $isMarked
        ]);
    }

    // --- StoreAttendance Method ---
    public function StoreAttendance(Request $request)
    {
        $user = auth()->user();
        $scope = $this->reportScope();
        $isAdmin = $scope === null; // admin / superadmin (receptionist / accountant route permission se pehle hi block)

        // Ab line 199 par ye error nahi aayega
        Log::info("Logged In User ID: " . $user->id);

        $request->validate([
            'attendance_date' => 'required|date',
            'class_id'        => 'required',
            'section_id'      => 'required',
            'status'          => 'nullable|array',
            'status.*'        => 'in:0,1,2,3,4',
        ]);

        // Leave (4) ko Holiday nahi banne dena: Holiday sirf holiday switch se (4 + remarks "Holiday")
        if (!$request->has('is_holiday') && $request->has('status')) {
            foreach ($request->status as $enrollment_id => $status) {
                if ((int) $status === Attendance::STATUS_LEAVE && strcasecmp(trim((string) ($request->remarks[$enrollment_id] ?? '')), 'Holiday') === 0) {
                    return response()->json(['status' => 'error', 'message' => 'Use the Holiday switch to mark a holiday.'], 422);
                }
            }
        }

        // 1. Authorization Check (Naya logic)
        if (!$isAdmin) {
            // Teacher sirf apni class-teacher class+section (active session); profile / assignment na ho to bhi block
            if (!$this->inReportScope($scope, $request->class_id, $request->section_id)) {
                if ($request->ajax() || $request->expectsJson()) {
                    return response()->json(['status' => 'error', 'message' => 'You are not authorized to mark attendance for this class or section.'], 422);
                }
                return redirect()->back()->with('error', 'You are not authorized to mark attendance for this class or section.');
            }
        }

        // Posted enrollment ids isi class + section + active session ke Active students ke hon (GetStudents wali query), warna hand-made POST
        if ($request->has('status')) {
            $validEnrollmentIds = Enrollment::whereHas('student')
                ->where('class_id', $request->class_id)
                ->where('section_id', $request->section_id)
                ->where(fn($q) => AcademicYear::whereClassSession($q))
                ->where('enroll_status', 1)
                ->pluck('id')
                ->all();
            if (array_diff(array_keys($request->status), $validEnrollmentIds)) {
                return response()->json(['status' => 'error', 'message' => 'Invalid student in attendance data. Please reload the page.'], 422);
            }
        }

        // 2. Date Gap Check (Purana logic)
        if (!$isAdmin) {
            $lastAttendance = Attendance::where('class_id', $request->class_id)
                ->where('section_id', $request->section_id)
                ->max('attendance_date');

            // Sirf aage ki taraf skip block hai; purani date edit allowed. Weekly off aur calendar off-day
            // (OffDays) gap mein ginti nahi hote: block tab jab beech ka koi working din unmarked ho
            $gapFrom = $lastAttendance ? Carbon::parse($lastAttendance)->addDay() : null;
            $gapTo = Carbon::parse($request->attendance_date)->subDay();
            if ($gapFrom && $gapFrom->lte($gapTo)) {
                $offDates = OffDays::dates($gapFrom, $gapTo);
                $weeklyOff = OffDays::weeklyOffDays($gapTo);
                $markedDates = Attendance::where('class_id', $request->class_id)
                    ->where('section_id', $request->section_id)
                    ->whereBetween('attendance_date', [$gapFrom->toDateString(), $gapTo->toDateString()])
                    ->pluck('attendance_date')
                    ->map(fn($d) => Carbon::parse($d)->toDateString())
                    ->flip();

                $missing = null;
                for ($d = $gapFrom->copy(); $d->lte($gapTo); $d->addDay()) {
                    if (isset($offDates[$d->toDateString()]) || in_array($d->format('l'), $weeklyOff, true) || $markedDates->has($d->toDateString())) {
                        continue;
                    }
                    $missing = $d->copy();
                    break;
                }

                if ($missing) {
                    $skipMsg = 'You cannot skip dates. Please mark attendance for ' . $missing->format('d-m-Y') . ' first.';
                    if ($request->ajax() || $request->expectsJson()) {
                        return response()->json(['status' => 'error', 'message' => $skipMsg], 422);
                    }
                    return redirect()->back()->with('error', $skipMsg);
                }
            }
        }

        // 2. Variables
        $date = $request->attendance_date;
        $class_id = $request->class_id;
        $section_id = $request->section_id;
        $activeSessionId = $this->getActiveSessionId();

        // Save se PEHLE check: is date ki attendance pehle se thi (Update) ya nayi hai (Save)
        $alreadyExists = Attendance::where('class_id', $class_id)
            ->where('section_id', $section_id)
            ->where('attendance_date', $date)
            ->exists();

        // 3. Database Transaction
        DB::transaction(function () use ($request, $date, $class_id, $section_id, $activeSessionId, $user) {

            if ($request->has('is_holiday') && $request->is_holiday == 'on') {
                Attendance::where('class_id', $class_id)
                    ->where('section_id', $section_id)
                    ->where('attendance_date', $date)
                    ->delete();

                $enrollments = Enrollment::whereHas('student')
                    ->where('class_id', $class_id)
                    ->where('section_id', $section_id)
                    ->where(fn($q) => AcademicYear::whereClassSession($q))
                    ->where('enroll_status', 1) // Holiday rows bhi sirf Active students ki
                    ->get();

                foreach ($enrollments as $e) {
                    Attendance::create([
                        'enrollment_id'   => $e->id,
                        'class_id'        => $class_id,
                        'section_id'      => $section_id,
                        'status'          => 4,
                        'attendance_date' => $date,
                        'remarks'         => 'Holiday',
                        'marked_via'      => 'manual',   // NAYA
                        'marked_by'       => $user->id,  // NAYA
                    ]);
                }
            } else if ($request->has('status')) {
                foreach ($request->status as $enrollment_id => $status) {
                    Attendance::updateOrCreate(
                        [
                            'enrollment_id'   => $enrollment_id,
                            'attendance_date' => $date
                        ],
                        [
                            'class_id'   => $class_id,
                            'section_id' => $section_id,
                            'status'     => $status,
                            'remarks'    => $request->remarks[$enrollment_id] ?? null,
                            'time_out'   => $request->time_out[$enrollment_id] ?? null,
                            'marked_via' => 'manual',
                            'marked_by'  => $user->id,   // already $user = auth()->user() upar defined hai
                        ]
                    );
                }
            }
        });

        // Admin/superadmin summary (holiday aur back-dated save = nahi). Din ka pehla save = poori summary,
        // us class-section ki summary pehle ja chuki ho (manual ya scan) to chhota "updated" note
        if ($request->has('status') && !($request->has('is_holiday') && $request->is_holiday == 'on') && Carbon::parse($date)->isToday()) {
            $first = Cache::add("att_summary:class:{$class_id}:{$section_id}:" . Carbon::parse($date)->toDateString(), true, now()->endOfDay());
            Notification::send(
                AttendanceSummaryNotification::recipients($user->id),
                AttendanceSummaryNotification::forClass($class_id, $section_id, $date, ($first ? 'Manual by ' : 'By ') . $user->name_with_role, !$first, $user)
            );
        }

        // Redirect path: teacher = apni class ka report (us date), admin/baqi = us class-section ka daily page (us date)
        $url = $isAdmin
            ? route('attendance.daily', ['class_id' => $class_id, 'section_id' => $section_id, 'date' => $date])
            : route('attendance.class_report', ['class_id' => $class_id, 'section_id' => $section_id, 'date' => $date]);

        // 4. Final Response
        if ($request->has('is_holiday') && $request->is_holiday == 'on') {

            return response()->json([
                'status' => 'success',
                'message' => \Carbon\Carbon::parse($date)->format('d-m-Y') . ' has been marked as a Holiday!',
                'redirect' => $url
            ]);
        } else if ($request->has('status')) {
            // $alreadyExists upar save se pehle nikala hai (Update vs Save)
            $msg = $alreadyExists ? 'Attendance updated successfully!' : 'Attendance saved successfully!';

            return response()->json([
                'status' => 'success',
                'message' => $msg,
                'redirect' => $url
            ]);
        }

        return response()->json(['status' => 'error', 'message' => 'No attendance data found to save.'], 400);
    }

    // --- EditAttendance Method ---
    public function EditAttendance($id, Request $request)
    {

        $user = auth()->user();

        // Authorization Check for Teacher (apni class-teacher class+section; admin / superadmin ka scope null)
        if (!$this->inReportScope($this->reportScope(), $id, $request->query('section_id'))) {
            return redirect()->back()->with(['message' => 'You are not authorized to edit attendance for this class.', 'alert-type' => 'error']);
        }


        $section_id = $request->query('section_id');
        $date = $request->query('attendance_date', date('Y-m-d'));
        $activeSessionId = $this->getActiveSessionId(); // Session ID fetch

        // Yahan variable ka naam 'classes' rakhein taake view mein error na aaye
        $classes = SchoolClass::all();
        $sections = Section::all();
        $currentClass = SchoolClass::find($id);

        if (!$currentClass) return "Class not found!";

        $students = Enrollment::whereHas('student')
            ->where('class_id', $id)
            ->where('section_id', $section_id)
            ->where(fn($q) => AcademicYear::whereClassSession($q)) // FILTER ADDED
            ->where('enroll_status', 1) // sirf Active enrollment
            ->with(['student', 'attendance' => function ($q) use ($date) {
                $q->where('attendance_date', $date);
            }])->get();

        // Compact mein 'classes' pass karein
        return view('admin.attendance.index_attendance', [
            'classes'        => $classes,
            'sections'       => $sections,
            'students'       => $students,
            'selected_class' => $id,
            'selected_date'  => $date,
            'section_id'     => $section_id
        ]);
    }

    // --- MarkClassDeparture Method (Updated) ---
    public function markClassDeparture(Request $request)
    {
        $request->validate([
            'class_id' => 'required',
            'section_id' => 'required',
            'attendance_date' => 'required|date',
            'departure_time' => 'required|date_format:H:i'
        ]);

        $activeSessionId = $this->getActiveSessionId();

        // Sirf current session ke students ka hi record update ho; jis ka time_out pehle se hai (scan) wo nahi badalta.
        // Model save() se guzarta hai taake parent ko "left school" alert jaye (query-builder update mein event nahi chalta)
        $rows = Attendance::with(['enrollment.student.parent.user', 'enrollment.schoolClass', 'enrollment.section'])
            ->where('attendance_date', $request->attendance_date)
            ->where('class_id', $request->class_id)
            ->where('section_id', $request->section_id)
            ->whereIn('status', [1, 2])
            ->whereNull('time_out')
            ->whereHas('enrollment', fn($q) => AcademicYear::whereClassSession($q)) // Session filter (gap class = pichla session)
            ->get();

        DB::transaction(function () use ($rows, $request) {
            foreach ($rows as $row) {
                $row->update(['time_out' => $request->departure_time]);
            }
        });

        return response()->json(['success' => "Departure time updated for {$rows->count()} student(s)!"]);
    }

    // --- ViewMyAttendance Method (Updated) ---
    public function viewMyAttendance(Request $request)
    {
        $user = auth()->user();
        $studentId = session('active_student_id');
        $activeSessionId = $this->getActiveSessionId(); // Session ID fetch

        if (!$studentId) {
            return redirect()->back()->with('error', 'Please select a student first.');
        }

        $student = Student::with(['currentEnrollment.schoolClass', 'currentEnrollment.section'])
            ->findOrFail($studentId);

        if ($user->hasRole('student') && $student->user_id !== $user->id) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        // Active enrollment ka check (session wise)
        $enrollment = Enrollment::where('student_id', $student->id)
            ->where(fn($q) => AcademicYear::whereCurrentOrGap($q))
            ->first();

        if (!$enrollment) {
            return redirect()->back()->with('error', 'Active enrollment for this session not found.');
        }

        // Academic year ki range: start se aaj tak (future mahine navigation mein nahi)
        $today = now()->startOfDay();
        $academicYear = AcademicYear::find($enrollment->academic_year_id);
        // Enrollment ki apni year row + class ki dates (class group override ho to us ki)
        [$yearStart, $yearEnd] = $academicYear ? $academicYear->datesForClass((int) $enrollment->class_id) : [null, null];
        $rangeStart = ($academicYear && $yearStart)
            ? $yearStart->copy()->startOfDay()
            : $today->copy()->startOfYear();
        $rangeEnd = ($academicYear && $yearEnd)
            ? $yearEnd->copy()->startOfDay()
            : $today->copy()->endOfYear()->startOfDay();
        if ($rangeEnd->gt($today)) {
            $rangeEnd = $today->copy();
        }
        if ($rangeEnd->lt($rangeStart)) {
            $rangeEnd = $rangeStart->copy();
        }

        // ?month=&year= GET params: galat/khali ho to default (rangeEnd ka mahina), redirect ya error nahi
        $reqMonth = (int) $request->query('month');
        $reqYear = (int) $request->query('year');
        $selectedMonth = ($reqMonth >= 1 && $reqMonth <= 12 && $reqYear >= 2000 && $reqYear <= 2100)
            ? Carbon::create($reqYear, $reqMonth, 1)->startOfDay()
            : $rangeEnd->copy()->startOfMonth();
        if ($selectedMonth->lt($rangeStart->copy()->startOfMonth())) {
            $selectedMonth = $rangeStart->copy()->startOfMonth();
        }
        if ($selectedMonth->gt($rangeEnd->copy()->startOfMonth())) {
            $selectedMonth = $rangeEnd->copy()->startOfMonth();
        }

        // Attendance fetch (Session + Month/Year wise)
        $allAttendance = Attendance::where('enrollment_id', $enrollment->id)
            ->whereMonth('attendance_date', $selectedMonth->month)
            ->whereYear('attendance_date', $selectedMonth->year)
            ->get();

        $matrix = [];
        $stats = ['P' => 0, 'A' => 0, 'L' => 0, 'H' => 0, 'F' => 0];

        foreach ($allAttendance as $att) {
            $day = \Carbon\Carbon::parse($att->attendance_date)->format('j');
            $matrix[$day] = $att->status;

            // Mapping status logic...
            if ($att->status == 1) $stats['P']++;
            if ($att->status == 0) $stats['A']++;
            if ($att->status == 2) $stats['L']++;
            if ($att->status == 3) $stats['H']++;
            if ($att->status == 4) $stats['F']++;
        }

        // Student page ka data (calendar, legend, rings, yearly): sab dayKey() se, taake cards/legend/% ek hi rule par chalein
        $yearRows = Attendance::where('enrollment_id', $enrollment->id)
            ->whereBetween('attendance_date', [$rangeStart->toDateString(), $rangeEnd->toDateString()])
            ->get()
            ->keyBy(fn($a) => Carbon::parse($a->attendance_date)->toDateString());
        $offDates = OffDays::dates($rangeStart, $rangeEnd->copy()->endOfMonth());
        $weeklyOff = ($academicYear && is_array($academicYear->weekly_off_days)) ? $academicYear->weekly_off_days : ['Sunday'];

        $legend = ['present' => 0, 'absent' => 0, 'late' => 0, 'halfday' => 0, 'leave' => 0, 'holiday' => 0];
        $calendar = array_fill(0, $selectedMonth->dayOfWeekIso - 1, null); // Monday-first padding
        for ($d = 1; $d <= $selectedMonth->daysInMonth; $d++) {
            $date = $selectedMonth->copy()->day($d);
            $dateStr = $date->toDateString();
            $key = $date->lt($rangeStart)
                ? 'none'
                : $this->dayKey($yearRows->get($dateStr), $dateStr, $offDates, $weeklyOff, $today);
            $cssKey = $key === 'weekoff' ? 'holiday' : $key; // weekly off aur holiday ek hi rang
            // Future holidays calendar mein grey dikhte hain par count nahi hote (sirf aaj tak)
            if (isset($legend[$cssKey]) && !$date->gt($today)) {
                $legend[$cssKey]++;
            }
            $calendar[] = ['day' => $d, 'date' => $dateStr, 'key' => $cssKey, 'isToday' => $date->eq($today), 'isFuture' => $date->gt($today)];
        }
        $calendar = array_chunk($calendar, 7);
        $lastWeek = count($calendar) - 1;
        $calendar[$lastWeek] = array_pad($calendar[$lastWeek], 7, null);
        $monthPercent = $this->attendancePercent(['P' => $legend['present'], 'A' => $legend['absent'], 'L' => $legend['late'], 'H' => $legend['halfday']]);

        // Yearly: academic year ke har mahine ka din-by-din status + counts + %
        $yearMonths = [];
        $yearTotals = ['P' => 0, 'A' => 0, 'L' => 0, 'H' => 0, 'F' => 0];
        for ($cursor = $rangeStart->copy()->startOfMonth(); $cursor->lte($rangeEnd); $cursor->addMonth()) {
            $days = [];
            $counts = ['P' => 0, 'A' => 0, 'L' => 0, 'H' => 0, 'F' => 0];
            for ($d = 1; $d <= $cursor->daysInMonth; $d++) {
                $date = $cursor->copy()->day($d);
                $dateStr = $date->toDateString();
                $key = $date->lt($rangeStart)
                    ? 'none'
                    : $this->dayKey($yearRows->get($dateStr), $dateStr, $offDates, $weeklyOff, $today);
                $days[$d] = $key;
                $letter = ['present' => 'P', 'absent' => 'A', 'late' => 'L', 'halfday' => 'H', 'leave' => 'F'][$key] ?? null;
                if ($letter) {
                    $counts[$letter]++;
                    $yearTotals[$letter]++;
                }
            }
            $yearMonths[] = [
                'label' => $cursor->format('M'),
                'year' => $cursor->year,
                'month' => $cursor->month,
                'days' => $days,
                'counts' => $counts,
                'percent' => $this->attendancePercent($counts),
            ];
        }
        $yearPercent = $this->attendancePercent($yearTotals);

        $todayKey = $this->dayKey($yearRows->get($today->toDateString()), $today->toDateString(), $offDates, $weeklyOff, $today);
        if ($todayKey === 'weekoff') {
            $todayKey = 'holiday';
        }
        $todayLabels = ['present' => 'Present', 'absent' => 'Absent', 'late' => 'Late', 'halfday' => 'Half-day', 'leave' => 'Leave', 'holiday' => 'Holiday', 'unmarked' => 'Not marked'];
        $todayInfo = ['date' => $today, 'key' => $todayKey, 'label' => $todayLabels[$todayKey]];

        $prevMonth = $selectedMonth->copy()->subMonth()->gte($rangeStart->copy()->startOfMonth()) ? $selectedMonth->copy()->subMonth() : null;
        $nextMonth = $selectedMonth->copy()->addMonth()->lte($rangeEnd) ? $selectedMonth->copy()->addMonth() : null;

        if ($user->hasRole('student')) {
            return view('student.attendance.view_myattendance', compact(
                'student', 'matrix', 'allAttendance', 'stats',
                'selectedMonth', 'prevMonth', 'nextMonth', 'monthPercent', 'yearPercent',
                'calendar', 'legend', 'yearMonths'
            ) + ['today' => $todayInfo]);
        } else {
            return view('admin.attendance.student_view_attendance', compact('student', 'enrollment', 'matrix', 'allAttendance', 'stats'));
        }
    }
    // End Method

    // Ek din ka status key. Priority: attendance row (0-3, 4) > calendar holiday > weekly off > future/unmarked
    private function dayKey($row, string $date, array $offDates, array $weeklyOff, Carbon $today): string
    {
        if ($row) {
            $status = (int) $row->status;
            if ($status === 4) {
                // Status 4 + remarks Holiday = holiday, warna leave
                return strtolower(trim((string) $row->remarks)) === 'holiday' ? 'holiday' : 'leave';
            }
            $map = [0 => 'absent', 1 => 'present', 2 => 'late', 3 => 'halfday'];
            if (isset($map[$status])) {
                return $map[$status];
            }
        }
        if (isset($offDates[$date])) {
            return 'holiday';
        }
        $d = Carbon::parse($date);
        if (in_array($d->format('l'), $weeklyOff, true)) {
            return 'weekoff';
        }
        return $d->gt($today) ? 'future' : 'unmarked';
    }
    // End Method

    // (P + L + 0.5 x H) / (P + L + H + A) x 100; Leave/holiday/unmarked shamil nahi. Denominator 0 = null
    private function attendancePercent(array $c): ?float
    {
        $total = $c['P'] + $c['L'] + $c['H'] + $c['A'];
        if ($total === 0) {
            return null;
        }
        return round((($c['P'] + $c['L'] + 0.5 * $c['H']) / $total) * 100, 1);
    }
    // End Method

    public function viewReport(Request $request)
    {
        $userId = Auth::id();
        $student = Student::where('user_id', $userId)->first();
        if (!$student) {
            return redirect()->back()->with('error', 'Student profile not found.');
        }
        $enrollment = Enrollment::where('student_id', $student->id)->latest()->first();
        if (!$enrollment) {
            return redirect()->back()->with('error', 'Enrollment not found.');
        }

        // Default range: 1 Month
        $startDate = $request->input('start_date', now()->subMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', now()->format('Y-m-d'));

        $attendanceRecords = Attendance::with(['enrollment.student.parent', 'enrollment.schoolClass', 'enrollment.section', 'enrollment.group'])
            ->where('enrollment_id', $enrollment->id)
            ->whereBetween('attendance_date', [$startDate, $endDate])
            ->latest('attendance_date')
            ->get();

        return view('admin.attendance.student_report_attendance', compact('student', 'attendanceRecords', 'startDate', 'endDate'));
    }

    // Scan scope: null = full access (admin / superadmin / receptionist gate).
    // Teacher = apni class-teacher assignment(s) (active session) ki collection; assignment na ho to empty (fail closed)
    private function scanScope()
    {
        $user = auth()->user();

        if ($user->enabledRoleNames()->intersect(['admin', 'superadmin', 'receptionist'])->isNotEmpty()) {
            return null;
        }

        $teacher = Teacher::where('user_id', $user->id)->first();
        if (!$teacher) {
            return collect();
        }

        return TeacherAssignment::with(['schoolClass', 'section'])
            ->where('teacher_id', $teacher->id)
            ->where(fn($q) => AcademicYear::whereClassSession($q))
            ->get();
    }

    public function ScanAttendance()
    {
        $scope       = $this->scanScope();
        $classScoped = $scope !== null;
        $noClass     = $classScoped && $scope->isEmpty();
        $scopeLabel  = $classScoped
            ? $scope->map(fn($a) => optional($a->schoolClass)->name . ' - ' . optional($a->section)->name)->implode(', ')
            : null;

        $siteSetting = \App\Models\SiteSetting::current();

        return view('admin.attendance.scan_attendance', compact('classScoped', 'noClass', 'scopeLabel', 'siteSetting'));
    }
    // End Method

    public function GetLatestScan()
    {
        // Class-scoped teacher ko gate ka global latest-scan card nahi dikhana
        if ($this->scanScope() !== null) {
            return response()->json([]);
        }

        return response()->json(Cache::get('kiosk_latest_scan', []));
    }
    // End Method

    public function StoreScanAttendance(Request $request)
    {
        $request->validate([
            'code'      => 'required|string',
            'device_id' => 'nullable|string',
        ]);

        $code = preg_replace('/\s+/', '', ltrim(trim($request->code), '#')); // leading "#" aur spaces hata do

        // Naye card ka QR poora URL hai (.../verify/{code}): sirf code nikal lo, purana plain token waisa hi chalta hai
        if (preg_match('~/verify/([A-Za-z0-9-]+)/?(?:[?#].*)?$~i', $code, $m)) {
            $code = $m[1];
        }

        // Scope server-side (client par bharosa nahi): null = full, collection = teacher ki apni class(es)
        $scope = $this->scanScope();
        if ($scope !== null && $scope->isEmpty()) {
            return response()->json(['status' => 'error', 'message' => 'No class assigned to you for the current session.'], 403);
        }
        $staffDenied = response()->json(['status' => 'error', 'message' => 'Staff attendance cannot be marked from the teacher portal.'], 403);

        // STEP 1: QR/Barcode code se owner dhoondo — Student ya Staff dono isi table se aate hain
        $qrRecord = QrCode::where('code', $code)->first();

        if ($qrRecord && $qrRecord->owner) {
            if ($qrRecord->owner_type === Student::class) {
                return $this->handleStudentScan($qrRecord->owner, $request->device_id, $scope);
            }
            if ($qrRecord->owner_type === User::class) {
                if ($scope !== null) {
                    return $staffDenied;
                }
                // QR path par bhi STEP 2 jaisa rule: inactive user / trashed profile ka card scan nahi hota
                $qrStaff = $qrRecord->owner;
                if ((int) $qrStaff->status !== 1 || $qrStaff->isStaffTrashed()) {
                    return response()->json(['status' => 'error', 'message' => 'This staff card is inactive.'], 403);
                }
                return $this->handleStaffScan($qrRecord->owner, $request->device_id);
            }
        }

        // STEP 1b: printed card ka code (STU-{id}-xxxx / STF-{id}-xxxx) jiska qr_codes row DB import mein mit gaya: id se owner
        $cardStudentId = $cardStaffId = null;
        if (!$qrRecord && preg_match('/^(STU|STF)-(\d+)-[A-Za-z0-9]{10}$/i', $code, $m)) {
            if (strtoupper($m[1]) === 'STU') {
                $cardStudentId = (int) $m[2];
            } else {
                $cardStaffId = (int) $m[2];
            }
        }

        // STEP 2: Staff ka Employee ID (digits-only, jaisa 10001 teacher / 20001 receptionist / 30001 accountant / 40001 librarian) — manual type ke liye, saare staff roles
        // users.username = staff ID hota hai (unique). Sirf active user (status 1), non-trashed profile wala staff
        // (profile na ho ya trashed ho to whereHas fail = seeder/trashed users scan nahi honge; librarian profile abhi nahi, T123)
        $staffUser = User::role(['teacher', 'receptionist', 'accountant', 'librarian'])
            ->when($cardStaffId, fn($q) => $q->whereKey($cardStaffId), fn($q) => $q->where('username', $code))
            ->where('status', 1)
            ->where(function ($q) {
                $q->whereHas('teacher')->orWhereHas('receptionist')->orWhereHas('accountant')->orWhereHas('librarian');
            })
            ->with('roles')
            ->first();
        if ($staffUser) {
            if ($scope !== null) {
                return $staffDenied;
            }
            return $this->handleStaffScan($staffUser, $request->device_id);
        }

        // STEP 3: Roll No (current session); teacher ke liye sirf apni class-section ke andar
        $activeSessionId = $this->getActiveSessionId();
        $enrollmentsByRoll = Enrollment::with('student')
            ->where('roll_no', $code)
            ->where(fn($q) => AcademicYear::whereClassSession($q))
            ->where('enroll_status', 1) // sirf Active enrollment
            ->whereHas('student') // soft-deleted student skip
            ->when($scope !== null, function ($q) use ($scope) {
                $q->where(function ($w) use ($scope) {
                    foreach ($scope as $a) {
                        $w->orWhere(fn($x) => $x->where('class_id', $a->class_id)->where('section_id', $a->section_id));
                    }
                });
            })
            ->get();
        if ($enrollmentsByRoll->count() > 1) { // roll no sirf class+section ke andar unique hai
            return response()->json(['status' => 'error', 'message' => 'Roll no matches more than one student. Use admission no.'], 422);
        }
        $enrollmentByRoll = $enrollmentsByRoll->first();
        if ($enrollmentByRoll && $enrollmentByRoll->student) { // soft-deleted student = null, scan aage "Invalid code" par jaye
            return $this->handleStudentScan($enrollmentByRoll->student, $request->device_id, $scope);
        }

        // STEP 4: Admission No
        $student = $cardStudentId ? Student::find($cardStudentId) : Student::where('admission_no', $code)->first();
        if ($student) {
            return $this->handleStudentScan($student, $request->device_id, $scope);
        }

        return response()->json(['status' => 'error', 'message' => 'Invalid code. No matching student or staff found.'], 404);
    }

    // ==========================================
    // Time compare karke Present/Late decide karna — dono (student/staff) ke liye common
    // ==========================================
    protected function isLate($scannedAt)
    {
        $timing = SchoolTiming::active();

        if (!$timing) {
            return false; // koi active timing set nahi — default Present
        }

        $graceLimit = Carbon::parse($timing->start_time)->addMinutes($timing->late_grace_minutes);
        $scanTime   = Carbon::parse($scannedAt->format('H:i:s'));

        return $scanTime->gt($graceLimit);
    }

    // ==========================================
    // STUDENT scan handle karna (purana logic yahan move hua, + late-detection add hui)
    // ==========================================
    protected function handleStudentScan(Student $student, $deviceId, $scope = null)
    {
        $activeSessionId = $this->getActiveSessionId();
        $student->load('parent');

        $enrollment = Enrollment::with(['schoolClass', 'section', 'group'])
            ->where('student_id', $student->id)
            ->where(fn($q) => AcademicYear::whereCurrentOrGap($q))
            ->first();

        // Teacher scope: sirf apni class-section ka student; baqi reject, koi record save nahi (kisi write se pehle)
        if ($scope !== null && (!$enrollment || !$scope->contains(fn($a) => $a->class_id == $enrollment->class_id && $a->section_id == $enrollment->section_id))) {
            return response()->json([
                'status'  => 'error',
                'message' => "{$student->first_name} is not in your class. Attendance not saved.",
            ], 403);
        }

        // School Left student ki card scan par attendance nahi lagti (kuch save nahi hota)
        if ($enrollment && (int) $enrollment->enroll_status === Enrollment::STATUS_LEFT) {
            $data = [
                'status'  => 'error',
                'message' => "{$student->first_name} has left the school. Attendance not saved.",
            ];
            $data['scan_id'] = now()->format('YmdHisv') . '-' . uniqid();
            if ($scope === null) { Cache::put('kiosk_latest_scan', $data, now()->addMinutes(2)); } // teacher scan gate screen par publish nahi hota

            return response()->json($data, 403);
        }

        if (!$enrollment) {
            $data = [
                'status'  => 'error',
                'message' => "{$student->first_name}'s active enrollment not found for this session.",
            ];
            $data['scan_id'] = now()->format('YmdHisv') . '-' . uniqid();
            if ($scope === null) { Cache::put('kiosk_latest_scan', $data, now()->addMinutes(2)); } // teacher scan gate screen par publish nahi hota

            return response()->json($data, 404);
        }

        $studentInfo = [
            'name'          => trim($student->first_name . ' ' . $student->last_name),
            'father_name'   => $student->parent->father_name ?? 'N/A',
            'class_section' => ($enrollment->schoolClass->name ?? '') . ' - ' . ($enrollment->section->name ?? ''),
            'roll_no'       => $enrollment->roll_no,
            'admission_no'  => $student->admission_no,
            'admission_date' => $student->admission_date ? Carbon::parse($student->admission_date)->format('d-m-Y') : null,
            'group'         => optional($enrollment->group)->name,
            'photo'         => $student->photo_url,
            'date'          => now()->format('d-m-Y'),
            'time'          => now()->format('h:i A'),
        ];

        $today = date('Y-m-d');
        $existing = Attendance::with('markedBy.roles')
            ->where('enrollment_id', $enrollment->id)
            ->where('attendance_date', $today)
            ->first();

        // Marked By: naya scan = abhi wala user, warna pehle scan karne wala
        $studentInfo['marked_by'] = $existing ? optional($existing->markedBy)->name_with_role : auth()->user()->name_with_role;

        if (!$existing) {
            $now = now();
            $status = $this->isLate($now) ? Attendance::STATUS_LATE : Attendance::STATUS_PRESENT;

            Attendance::create([
                'enrollment_id'   => $enrollment->id,
                'class_id'        => $enrollment->class_id,
                'section_id'      => $enrollment->section_id,
                'attendance_date' => $today,
                'status'          => $status,
                'marked_via'      => 'device',
                'marked_by'       => auth()->id(),
                'device_id'       => $deviceId,
                'scanned_at'      => $now,
            ]);

            $data = [
                'status'    => 'success',
                'scan_type' => 'checkin',
                'message'   => $status === Attendance::STATUS_LATE
                    ? "Welcome, {$student->first_name}! (Late)"
                    : "Welcome, {$student->first_name}!",
                'is_late'   => $status === Attendance::STATUS_LATE,
                'student'   => $studentInfo,
            ];
            $data['scan_id'] = now()->format('YmdHisv') . '-' . uniqid();
            if ($scope === null) { Cache::put('kiosk_latest_scan', $data, now()->addMinutes(2)); } // teacher scan gate screen par publish nahi hota

            return response()->json($data);
        }

        // T309: Holiday row par scan = koi write nahi
        if ((int) $existing->status === Attendance::STATUS_LEAVE && strcasecmp(trim((string) $existing->remarks), 'Holiday') === 0) {
            $data = [
                'status'    => 'info',
                'scan_type' => 'already_done',
                'message'   => "Today is a holiday for {$student->first_name}'s class. Attendance not changed.",
                'student'   => $studentInfo,
            ];
            $data['scan_id'] = now()->format('YmdHisv') . '-' . uniqid();
            if ($scope === null) { Cache::put('kiosk_latest_scan', $data, now()->addMinutes(2)); } // teacher scan gate screen par publish nahi hota

            return response()->json($data);
        }

        // T309: manual row (Absent/Leave, ya Present jisne abhi scan nahi kiya aur chutti ka waqt nahi hua) par pehla scan = arrival, checkout nahi
        if (is_null($existing->time_out)) {
            $timing   = SchoolTiming::active();
            $afterEnd = $timing && now()->format('H:i:s') >= $timing->end_time; // chutti ke baad scan = asli checkout
            $wasAbsent = in_array((int) $existing->status, [Attendance::STATUS_ABSENT, Attendance::STATUS_LEAVE], true);

            if ($wasAbsent || (is_null($existing->scanned_at) && !$afterEnd)) {
                $now = now();
                $arrival = ['scanned_at' => $now, 'device_id' => $deviceId];
                if ($wasAbsent) {
                    // Absent/Leave se Present/Late: status badla to parent ko ek "Marked ..." alert (Attendance::booted())
                    $arrival['status']    = $this->isLate($now) ? Attendance::STATUS_LATE : Attendance::STATUS_PRESENT;
                    $arrival['marked_by'] = auth()->id();
                    $studentInfo['marked_by'] = auth()->user()->name_with_role;
                }
                $existing->update($arrival);

                $isLateRow = (int) $existing->status === Attendance::STATUS_LATE;
                $data = [
                    'status'    => 'success',
                    'scan_type' => 'checkin',
                    'message'   => $isLateRow
                        ? "Welcome, {$student->first_name}! (Late)"
                        : "Welcome, {$student->first_name}!",
                    'is_late'   => $isLateRow,
                    'student'   => $studentInfo,
                ];
                $data['scan_id'] = now()->format('YmdHisv') . '-' . uniqid();
                if ($scope === null) { Cache::put('kiosk_latest_scan', $data, now()->addMinutes(2)); } // teacher scan gate screen par publish nahi hota

                return response()->json($data);
            }
        }

        if (is_null($existing->time_out)) {
            $existing->update(['time_out' => now()->format('H:i:s')]);

            $data = [
                'status'    => 'success',
                'scan_type' => 'checkout',
                'message'   => "Good Bye, {$student->first_name}!",
                'student'   => $studentInfo,
            ];
            $data['scan_id'] = now()->format('YmdHisv') . '-' . uniqid();
            if ($scope === null) { Cache::put('kiosk_latest_scan', $data, now()->addMinutes(2)); } // teacher scan gate screen par publish nahi hota

            return response()->json($data);
        }

        $data = [
            'status'    => 'info',
            'scan_type' => 'already_done',
            'message'   => "{$student->first_name} already checked out at " . Carbon::parse($existing->time_out)->format('h:i A'),
            'student'   => $studentInfo,
        ];
        $data['scan_id'] = now()->format('YmdHisv') . '-' . uniqid();
        if ($scope === null) { Cache::put('kiosk_latest_scan', $data, now()->addMinutes(2)); } // teacher scan gate screen par publish nahi hota

        return response()->json($data);
    }

    // ==========================================
    // STAFF scan handle karna — same 3-case pattern
    // ==========================================
    protected function handleStaffScan(User $staffUser, $deviceId)
    {
        // Joining date teacher/receptionist/accountant profile se (kiosk public screen hai, isliye phone nahi dikhate)
        $staffUser->loadMissing(['teacher', 'receptionist', 'accountant', 'librarian']);
        $profile     = $staffUser->teacher ?: ($staffUser->receptionist ?: ($staffUser->accountant ?: $staffUser->librarian));
        $joiningDate = ($profile && $profile->joining_date) ? Carbon::parse($profile->joining_date)->format('d-m-Y') : null;

        $staffInfo = [
            'type'     => 'staff', // kiosk JS isi se staff card render karta hai
            'name'     => $staffUser->name,
            'role'     => ucfirst((string) optional($staffUser->roles->first())->name),
            'staff_id' => $staffUser->staff_code, // e.g. NAWAL004
            'photo'    => $staffUser->photo_url, // Teachers list wala same source (User::photo_url)
            'joining_date' => $joiningDate,
            'date'  => now()->format('d-m-Y'),
            'time'  => now()->format('h:i A'),
        ];

        $today = date('Y-m-d');
        $existing = StaffAttendance::with('markedBy.roles')
            ->where('user_id', $staffUser->id)
            ->where('date', $today)
            ->first();

        $staffInfo['marked_by'] = $existing ? optional($existing->markedBy)->name_with_role : auth()->user()->name_with_role;

        if (!$existing) {
            $now = now();
            // Late tracking baad mein: staff_attendances.status enum mein 'late' nahi (strict mode mein insert fail),
            // isliye abhi Present save hota hai. marked_via/device_id columns table mein nahi hain (scanned_at hai: T309).
            $status = 'present';
            $isLate = $status === 'late'; // message/card saved row status se (students jaisa); abhi hamesha false

            StaffAttendance::create([
                'user_id'    => $staffUser->id,
                'date'       => $today,
                'status'     => $status,
                'marked_by'  => auth()->id(),
                'marked_at'  => $now,
                'scanned_at' => $now,
            ]);

            $data = [
                'status'    => 'success',
                'scan_type' => 'checkin',
                'message'   => $isLate
                    ? "Welcome, {$staffUser->name}! (Late)"
                    : "Welcome, {$staffUser->name}!",
                'is_late'   => $isLate,
                'student'   => $staffInfo, // frontend key wahi rakha, taake existing UI bina change ke chale
            ];
            $data['scan_id'] = now()->format('YmdHisv') . '-' . uniqid();
            Cache::put('kiosk_latest_scan', $data, now()->addMinutes(2));

            return response()->json($data);
        }

        // T309: manual row (Absent/Leave, ya Present jisne abhi scan nahi kiya aur chutti ka waqt nahi hua) par pehla scan = arrival, checkout nahi
        if (is_null($existing->time_out)) {
            $timing    = SchoolTiming::active();
            $afterEnd  = $timing && now()->format('H:i:s') >= $timing->end_time; // chutti ke baad scan = asli checkout
            $wasAbsent = in_array($existing->status, ['absent', 'leave'], true);

            if ($wasAbsent || (is_null($existing->scanned_at) && !$afterEnd)) {
                $now = now();
                $arrival = ['scanned_at' => $now];
                if ($wasAbsent) {
                    // StaffAttendanceController ke $setMarkedAt jaisa: absent/leave se present par marked_at + marked_by naye
                    $arrival['status']    = 'present';
                    $arrival['marked_at'] = $now;
                    $arrival['marked_by'] = auth()->id();
                    $staffInfo['marked_by'] = auth()->user()->name_with_role;
                }
                $existing->update($arrival);

                $isLate = $existing->status === 'late'; // saved row status se (students jaisa); enum mein 'late' nahi = abhi hamesha false
                $data = [
                    'status'    => 'success',
                    'scan_type' => 'checkin',
                    'message'   => $isLate
                        ? "Welcome, {$staffUser->name}! (Late)"
                        : "Welcome, {$staffUser->name}!",
                    'is_late'   => $isLate,
                    'student'   => $staffInfo,
                ];
                $data['scan_id'] = now()->format('YmdHisv') . '-' . uniqid();
                Cache::put('kiosk_latest_scan', $data, now()->addMinutes(2));

                return response()->json($data);
            }
        }

        if (is_null($existing->time_out)) {
            $existing->update(['time_out' => now()->format('H:i:s')]);

            $data = [
                'status'    => 'success',
                'scan_type' => 'checkout',
                'message'   => "Good Bye, {$staffUser->name}!",
                'student'   => $staffInfo,
            ];
            $data['scan_id'] = now()->format('YmdHisv') . '-' . uniqid();
            Cache::put('kiosk_latest_scan', $data, now()->addMinutes(2));

            return response()->json($data);
        }

        $data = [
            'status'    => 'info',
            'scan_type' => 'already_done',
            'message'   => "{$staffUser->name} already checked out at " . Carbon::parse($existing->time_out)->format('h:i A'),
            'student'   => $staffInfo,
        ];
        $data['scan_id'] = now()->format('YmdHisv') . '-' . uniqid();
        Cache::put('kiosk_latest_scan', $data, now()->addMinutes(2));

        return response()->json($data);
    }
    // End Method

    //  TEACHER K LIYE VIEW PAGE METHOD
    public function myClassAttendanceReport(Request $request)
    {
        $scope = $this->reportScope();

        // Ye teacher ka page hai; admin / receptionist / accountant (scope null) apne report index par
        if ($scope === null) {
            return redirect()->route('attendance.index');
        }
        if ($scope->isEmpty()) {
            return redirect()->back()->with('error', 'No class is assigned to you as class teacher.');
        }

        // Filter dates
        $startDate = $request->input('start_date', now()->format('Y-m-d'));
        $endDate = $request->input('end_date', now()->format('Y-m-d'));

        // Sirf apni class + section (active session) ka data; trashed student ka naam bhi dikhe
        $attendanceRecords = Attendance::with(['enrollment.student' => fn($q) => $q->withTrashed(), 'enrollment.schoolClass', 'enrollment.section', 'markedBy.roles'])
            ->where(function ($q) use ($scope) {
                foreach ($scope as $a) {
                    $q->orWhere(fn($w) => $w->where('class_id', $a->class_id)->where('section_id', $a->section_id));
                }
            })
            ->whereBetween('attendance_date', [$startDate, $endDate])
            ->orderBy('attendance_date', 'DESC')
            ->get()
            ->groupBy('attendance_date');

        return view('teacher.my_class_attendance', compact('attendanceRecords', 'startDate', 'endDate'));
    }
    // End Method

    // ==========================================
    // T205: read-only Class Attendance Report + Individual Student Report
    // ==========================================
    // attendances.status jo asal mein save hota hai: 1 Present, 0 Absent, 2 Late, 3 Half Day, 4 Leave (4 + remarks "Holiday" = holiday)
    private const REPORT_STATUSES = ['present' => 1, 'absent' => 0, 'late' => 2, 'half_day' => 3, 'leave' => 4];
    private const HOLIDAY_SQL = "(attendances.status = 4 AND LOWER(TRIM(COALESCE(attendances.remarks, ''))) = 'holiday')";

    // Report scope: null = sab classes (admin / superadmin / receptionist / accountant, sirf read).
    // Teacher = apni assignment(s) (active session); baqi roles empty (fail closed). Role = activeRoleName() (layout wala same source)
    private function reportScope()
    {
        $user = auth()->user();
        $role = $user->activeRoleName();

        // Superadmin hamesha admin jaisa (teacher branch se pehle), chahe doosra role pehle ho
        if ($user->isSuperAdmin() || in_array($role, ['admin', 'superadmin', 'receptionist', 'accountant'], true)) {
            return null;
        }
        if ($role !== 'teacher') {
            // Non-teacher role ko access-attendance grant ho to sab classes (read-only report), warna khali
            return $user->can('access-attendance') ? null : collect();
        }

        $teacher = Teacher::where('user_id', $user->id)->first();
        if (!$teacher) {
            return collect();
        }

        return TeacherAssignment::with(['schoolClass', 'section'])
            ->where('teacher_id', $teacher->id)
            ->where(fn($q) => AcademicYear::whereClassSession($q))
            ->get();
    }

    private function inReportScope($scope, $classId, $sectionId): bool
    {
        return $scope === null || $scope->contains(fn($a) => $a->class_id == $classId && $a->section_id == $sectionId);
    }

    // Query string validate karke filters banata hai. Return [filters, error message ya null]
    private function reportFilters(Request $request, ?array $defaultRange = null): array
    {
        $v = \Illuminate\Support\Facades\Validator::make($request->query(), [
            'date'       => 'nullable|date_format:Y-m-d',
            'from_date'  => 'nullable|date_format:Y-m-d',
            'to_date'    => 'nullable|date_format:Y-m-d',
            'status'     => 'nullable|in:' . implode(',', array_keys(self::REPORT_STATUSES)),
            'q'          => 'nullable|string|max:50',
            'page'       => 'nullable|integer|min:1',
            'session_id' => 'nullable|integer|exists:academic_years,id',
        ]);
        if ($v->fails()) {
            return [null, $v->errors()->first()];
        }

        $date = $request->query('date');
        // defaultRange (purana session): date / from / to na hon to current month ki jagah us session ki dates
        $from = $request->query('from_date') ?: ($date ?: ($defaultRange ? $defaultRange[0] : now()->startOfMonth()->toDateString()));
        $to   = $request->query('to_date') ?: ($date ?: ($defaultRange ? $defaultRange[1] : now()->toDateString()));

        if ($to < $from) {
            return [null, 'To date must be on or after From date.'];
        }
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 366) {
            return [null, 'Date range cannot be more than 366 days.'];
        }

        return [[
            'from'   => $from,
            'to'     => $to,
            'status' => $request->query('status') ?: null,
            'q'      => trim((string) $request->query('q')),
            'session_id' => (int) $request->query('session_id') ?: null,
        ], null];
    }

    // Session ki dates (class ke group override ke saath), end aaj tak clip. Return [from, to] ya null
    private function sessionDefaultRange(?AcademicYear $year, $classId): ?array
    {
        if (!$year) {
            return null;
        }
        [$start, $end] = $year->datesForClass((int) $classId);
        if (!$start || !$end) {
            return null;
        }
        $from = $start->toDateString();
        $to = min($end->toDateString(), now()->toDateString());

        return [$from, max($from, $to)];
    }

    // leave = status 4 jo holiday nahi; baqi statuses 1:1. Holiday rows Leave mein nahi ginti jati
    private function applyReportStatus($query, ?string $status): void
    {
        if (!$status) {
            return;
        }
        if ($status === 'leave') {
            $query->where('attendances.status', 4)->whereRaw('NOT ' . self::HOLIDAY_SQL);
            return;
        }
        $query->where('attendances.status', self::REPORT_STATUSES[$status]);
    }

    // Base query (sirf where + join, koi select / orderBy nahi): rows aur summary dono isi ko clone karte hain
    private function classReportBase($classId, $sectionId, array $f)
    {
        $query = Attendance::query()
            ->join('enrollments as e', 'e.id', '=', 'attendances.enrollment_id')
            ->leftJoin('students as s', 's.id', '=', 'e.student_id')
            ->where('attendances.class_id', $classId)
            ->where('attendances.section_id', $sectionId)
            ->whereBetween('attendances.attendance_date', [$f['from'], $f['to']])
            // session_id (admin filter) = us session ki enrollments; nahi to class ka apna session (gap rule)
            ->when(
                !empty($f['session_id']),
                fn($q) => $q->where('e.academic_year_id', $f['session_id']),
                fn($q) => $q->where(fn($w) => AcademicYear::whereClassSession($w, 'e.academic_year_id', 'e.class_id'))
            )
            ->whereNull('e.deleted_at');
        $this->applyReportStatus($query, $f['status']);

        if ($f['q'] !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $query->where(function ($w) use ($like) {
                $w->where('s.first_name', 'like', $like)
                    ->orWhere('s.last_name', 'like', $like)
                    ->orWhereRaw("CONCAT(s.first_name, ' ', s.last_name) like ?", [$like])
                    ->orWhere('s.admission_no', 'like', $like)
                    ->orWhere('e.roll_no', 'like', $like);
            });
        }

        return $query;
    }

    // Grouped count (status + holiday flag): P / A / L / H / F (leave) / HOL (holiday). Base ko clone karke, koi orderBy nahi
    private function reportCounts($base): array
    {
        $rows = (clone $base)->toBase()
            ->selectRaw('attendances.status as st, ' . self::HOLIDAY_SQL . ' as is_holiday, COUNT(*) as c')
            ->groupBy('st', 'is_holiday')
            ->get();

        $counts = ['P' => 0, 'A' => 0, 'L' => 0, 'H' => 0, 'F' => 0, 'HOL' => 0];
        foreach ($rows as $r) {
            $key = match ((int) $r->st) {
                1 => 'P',
                0 => 'A',
                2 => 'L',
                3 => 'H',
                default => ((int) $r->is_holiday === 1 ? 'HOL' : 'F'),
            };
            $counts[$key] += (int) $r->c;
        }

        return $counts;
    }

    public function classReport(Request $request, $class_id = null, $section_id = null)
    {
        $scope = $this->reportScope();

        // Class/section nahi diya: admin / receptionist / accountant ko report index, teacher ko apni class
        if ($class_id === null || $section_id === null) {
            if ($scope === null) {
                return redirect()->route('attendance.index');
            }
            if ($scope->count() === 1) {
                $a = $scope->first();
                return redirect()->route('attendance.class_report', ['class_id' => $a->class_id, 'section_id' => $a->section_id] + $request->query());
            }

            return view('admin.attendance.class_report', [
                'class' => null, 'section' => null, 'scope' => $scope, 'noClass' => $scope->isEmpty(),
                'rows' => null, 'summary' => null, 'filters' => null, 'studentCount' => 0,
            ]);
        }

        $class = SchoolClass::findOrFail($class_id);
        $section = Section::findOrFail($section_id);
        if (!$this->inReportScope($scope, $class->id, $section->id)) {
            abort(403);
        }

        // Session filter sirf admin / receptionist / accountant (scope null); teacher hamesha current session
        $pickedYear = $scope === null && (int) $request->query('session_id') > 0 ? AcademicYear::find((int) $request->query('session_id')) : null;
        [$filters, $error] = $this->reportFilters($request, $pickedYear && $pickedYear->id != $this->getActiveSessionId() ? $this->sessionDefaultRange($pickedYear, $class->id) : null);
        if ($error) {
            return redirect()->route('attendance.class_report', ['class_id' => $class->id, 'section_id' => $section->id])
                ->with(['message' => $error, 'alert-type' => 'error']);
        }
        // Current session = default rule (gap classes ke liye bhi), is liye filter null
        if ($scope !== null || $filters['session_id'] == $this->getActiveSessionId()) {
            $filters['session_id'] = null;
        }
        $sessions = $scope === null ? AcademicYear::orderByDesc('start_date')->get(['id', 'name', 'is_current']) : collect();

        $base = $this->classReportBase($class->id, $section->id, $filters);

        $rows = (clone $base)
            ->select('attendances.*')
            ->with(['enrollment.student' => fn($q) => $q->withTrashed(), 'markedBy.roles'])
            ->orderByDesc('attendances.attendance_date')
            ->orderByRaw('CAST(e.roll_no AS UNSIGNED), e.roll_no')
            ->orderBy('attendances.id')
            ->paginate(50)
            ->withQueryString();

        $summary = $this->reportCounts($base);
        // Card = table ke filtered rows ke DISTINCT students (card aur table hamesha match, purane inactive students ki history bhi)
        $studentCount = (clone $base)->distinct()->count('e.student_id');

        return view('admin.attendance.class_report', [
            'class' => $class, 'section' => $section, 'scope' => $scope, 'noClass' => false,
            'rows' => $rows, 'summary' => $summary, 'filters' => $filters, 'studentCount' => $studentCount,
            'sessions' => $sessions,
        ]);
    }
    // End Method

    // Daily page: ek class-section ki ek date ki attendance (read-only listing), save ke baad admin yahan aata hai
    public function dailyAttendance(Request $request, $class_id, $section_id)
    {
        $class = SchoolClass::findOrFail($class_id);
        $section = Section::findOrFail($section_id);
        if (!$this->inReportScope($this->reportScope(), $class->id, $section->id)) {
            abort(403);
        }

        $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $date = $request->query('date', now()->toDateString());

        $base = $this->classReportBase($class->id, $section->id, ['from' => $date, 'to' => $date, 'status' => null, 'q' => '']);

        $rows = (clone $base)
            ->select('attendances.*')
            ->with(['enrollment.student' => fn($q) => $q->withTrashed(), 'markedBy.roles'])
            ->orderByRaw('CAST(e.roll_no AS UNSIGNED), e.roll_no')
            ->orderBy('attendances.id')
            ->get();

        $summary = $this->reportCounts($base);

        // Total = is class-section ke Active students (GetStudents wali same query)
        $total = Enrollment::whereHas('student')
            ->where('class_id', $class->id)
            ->where('section_id', $section->id)
            ->where(fn($q) => AcademicYear::whereClassSession($q))
            ->where('enroll_status', 1)
            ->count();

        return view('admin.attendance.daily', compact('class', 'section', 'date', 'rows', 'summary', 'total'));
    }

    public function studentReport(Request $request, Enrollment $enrollment)
    {
        $scope = $this->reportScope();
        if ($scope !== null && (!AcademicYear::isClassSession($enrollment->academic_year_id, $enrollment->class_id)
            || !$this->inReportScope($scope, $enrollment->class_id, $enrollment->section_id))) {
            abort(403);
        }

        $enrollment->load(['student' => fn($q) => $q->withTrashed(), 'schoolClass', 'section']);

        // Purani session ki enrollment: date na ho to us session ki dates (current enrollment = current month, purana behaviour)
        $oldRange = AcademicYear::isClassSession($enrollment->academic_year_id, $enrollment->class_id)
            ? null
            : $this->sessionDefaultRange(AcademicYear::find($enrollment->academic_year_id), $enrollment->class_id);
        [$filters, $error] = $this->reportFilters($request, $oldRange);
        if ($error) {
            return redirect()->route('attendance.student_report', $enrollment->id)
                ->with(['message' => $error, 'alert-type' => 'error']);
        }

        // Base: sirf where (select / orderBy nahi); history, cards aur charts sab isi ko clone karte hain
        $base = Attendance::query()
            ->where('attendances.enrollment_id', $enrollment->id)
            ->whereBetween('attendances.attendance_date', [$filters['from'], $filters['to']]);
        $this->applyReportStatus($base, $filters['status']);

        $history = (clone $base)
            ->with('markedBy.roles')
            ->orderByDesc('attendances.attendance_date')
            ->orderByDesc('attendances.id')
            ->paginate(50)
            ->withQueryString();

        $summary = $this->reportCounts($base);
        $percent = $this->attendancePercent(['P' => $summary['P'], 'A' => $summary['A'], 'L' => $summary['L'], 'H' => $summary['H']]);

        // Monthly chart: mahine + status ke hisaab se grouped count
        $monthRows = (clone $base)->toBase()
            ->selectRaw("DATE_FORMAT(attendances.attendance_date, '%Y-%m') as ym, attendances.status as st, " . self::HOLIDAY_SQL . ' as is_holiday, COUNT(*) as c')
            ->groupBy('ym', 'st', 'is_holiday')
            ->orderBy('ym')
            ->get();
        $monthly = [];
        foreach ($monthRows as $r) {
            $monthly[$r->ym] = $monthly[$r->ym] ?? ['label' => Carbon::createFromFormat('Y-m-d', $r->ym . '-01')->format('M Y'), 'P' => 0, 'A' => 0, 'L' => 0, 'H' => 0, 'F' => 0];
            $key = match ((int) $r->st) {
                1 => 'P',
                0 => 'A',
                2 => 'L',
                3 => 'H',
                default => ((int) $r->is_holiday === 1 ? null : 'F'),
            };
            if ($key) {
                $monthly[$r->ym][$key] += (int) $r->c;
            }
        }

        // Session switcher: is student ki sab enrollments (sirf admin / receptionist / accountant)
        $enrollments = $scope === null
            ? Enrollment::with(['academicYear', 'schoolClass', 'section'])->where('student_id', $enrollment->student_id)->orderByDesc('id')->get()
            : collect();

        return view('admin.attendance.student_report', [
            'enrollment' => $enrollment, 'student' => $enrollment->student, 'history' => $history,
            'summary' => $summary, 'percent' => $percent, 'monthly' => array_values($monthly), 'filters' => $filters,
            'enrollments' => $enrollments,
        ]);
    }
    // End Method


}
