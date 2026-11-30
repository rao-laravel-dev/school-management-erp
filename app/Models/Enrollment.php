<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes; // 👈 1. Soft Delete support integration
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough; // 👈 Reverse relationship tracking ke liye

class Enrollment extends Model
{
    use SoftDeletes; // 👈 2. Soft Delete trait active ki

    // enroll_status 6 = School Left (SLC se); baqi codes upar fillable ke comment mein
    public const STATUS_LEFT = 6; // NEW 20-11-26

    protected $dates = ['deleted_at'];

    // Mass assignment se bachne aur data insertion ke liye fields
    protected $fillable = [
        'student_id',
        'academic_year_id',
        'class_id',
        'section_id',
        'group_id',
        'roll_no',
        'enroll_status' // ⚙️ (0=Inactive, 1=Active, 2=Promoted, 3=Detained, 4=Pending Approval, 5=Passed Out, 6=School Left)
    ];

    // T358 R0: last 2 digits of the session start year (2026-2027 -> 26)
    public static function rollYearPrefix(AcademicYear $year): string
    {
        if (!preg_match('/\d{4}/', (string) $year->name, $m)) {
            throw new \Exception("Academic year name '{$year->name}' has no 4-digit start year, cannot build a roll no.");
        }
        return substr($m[0], 2);
    }

    // T358 R0 (rev 2): roll no = YY (session start year) + CC (class roll code) + S (section digit) + NN (serial per class+section)
    // e.g. 2026-2027, Class 1, section A, 6th student = 2601106. Prefix YYCCS is unique per class+section, so a roll is unique school-wide.
    // Class code comes from SchoolClass::rollCode() (numeric_name); section digit = first letter of sections.name (A=1 ... I=9).
    public static function rollPrefix(AcademicYear $year, $class, $section): string
    {
        if (!$class) {
            throw new \Exception('Class not found, cannot build a roll no.');
        }
        if (!$section) {
            throw new \Exception('Section not found, cannot build a roll no.');
        }

        $letter = strtoupper(substr(trim((string) $section->name), 0, 1));
        if (!preg_match('/^[A-I]$/', $letter)) {
            throw new \Exception("Section '{$section->name}' cannot make a roll no: its name must start with a letter A to I (A=1 ... I=9).");
        }

        return self::rollYearPrefix($year) . $class->rollCode() . (ord($letter) - 64);
    }

    // True when $rollNo already is this prefix + 2-digit serial (old formats 10-A-01 / 260001 / 26011104 = false)
    public static function hasRollPrefix($rollNo, string $prefix): bool
    {
        return (bool) preg_match('/^' . $prefix . '[0-9]{2}$/', (string) $rollNo);
    }

    // Next free roll no for this class + section in the session. $after = last serial the caller already used (batch / retry), result is above it.
    // Callers keep their own retry loop (taken = same academic_year_id + same roll_no, any class, withTrashed).
    public static function nextRollNo(AcademicYear $year, $class, $section, int $after = 0): string
    {
        $prefix = self::rollPrefix($year, $class, $section);

        // max serial of this prefix in the session, including School Left and soft-deleted rows
        $maxSerial = (int) self::withTrashed()
            ->where('academic_year_id', $year->id)
            ->where('roll_no', 'REGEXP', '^' . $prefix . '[0-9]{2}$')
            ->selectRaw('MAX(CAST(SUBSTRING(roll_no, ' . (strlen($prefix) + 1) . ') AS UNSIGNED)) as max_serial')
            ->value('max_serial');

        $next = max($maxSerial, $after) + 1;
        if ($next > 99) {
            throw new \Exception('Section full (99 students), create another section.');
        }

        return $prefix . str_pad($next, 2, '0', STR_PAD_LEFT);
    }

    // T372 R2: is student ke subject ids jo uske group ke hisaab se banen (common = group NULL wali rows bhi shamil).
    // null = filter nahi (class grouped nahi: 2+ groups rule, ya student ka group abhi NULL). orWhere closure ke andar hai.
    public function groupSubjectIds(): ?array
    {
        if (!$this->group_id || empty(SchoolClass::classGroupIds($this->class_id))) {
            return null;
        }

        $gid = $this->group_id;

        return \Illuminate\Support\Facades\DB::table('class_subject')
            ->where('class_id', $this->class_id)
            ->where(function ($w) use ($gid) {
                $w->whereNull('group_id')->orWhere('group_id', $gid);
            })
            ->pluck('subject_id')
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    // T372 R2: marks entry ke liye sirf us subject ke group ke students. Class grouped nahi, ya subject common (NULL-group row) /
    // class se linked nahi = filter nahi. Group NULL wale students rehte hain ("No group" badge). orWhereNull closure ke andar,
    // taake caller ki class/section/session conditions se bahar na nikle.
    public function scopeForSubjectGroups($query, $classId, $subjectId)
    {
        if (empty(SchoolClass::classGroupIds($classId))) {
            return $query;
        }

        $rows = \Illuminate\Support\Facades\DB::table('class_subject')
            ->where('class_id', $classId)
            ->where('subject_id', $subjectId)
            ->pluck('group_id');

        if ($rows->isEmpty() || $rows->contains(fn($g) => $g === null)) {
            return $query;
        }

        $groupIds = $rows->map(fn($g) => (int) $g)->unique()->values()->all();

        return $query->where(function ($w) use ($groupIds) {
            $w->whereIn('enrollments.group_id', $groupIds)->orWhereNull('enrollments.group_id');
        });
    }

    // T356: the student's LATEST (non-deleted) enrollment is Passed Out (enroll_status 5); used by the Students list card / filter / export
    public function scopeLatestPassedOut($query)
    {
        return $query->where('enrollments.enroll_status', 5)
            ->whereRaw('enrollments.id = (select max(e2.id) from enrollments e2 where e2.student_id = enrollments.student_id and e2.deleted_at is null)');
    }

    // T381: same as the All Students DataTables search box. Every word (split on spaces, like DataTables "smart" search)
    // must match one of the list columns: full name, student / parent username, father name + phone, admission no,
    // roll no, class name, status label. Used by the list filter, Excel and PDF export so they always agree.
    public function scopeStudentListSearch($query, $keyword)
    {
        $words = preg_split('/\s+/', trim((string) $keyword), -1, PREG_SPLIT_NO_EMPTY);

        foreach ($words as $word) {
            $like = '%' . addcslashes($word, '\\%_') . '%';
            $statusCodes = [];
            foreach (Student::STATUS_LABELS as $code => $label) {
                if (stripos($label, $word) !== false) {
                    $statusCodes[] = $code;
                }
            }

            $query->where(function ($w) use ($like, $statusCodes) {
                $w->where('enrollments.roll_no', 'like', $like)
                    ->orWhereHas('schoolClass', fn($q) => $q->where('name', 'like', $like))
                    ->orWhereHas('student', function ($q) use ($like, $statusCodes) {
                        $q->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like])
                            ->orWhere('admission_no', 'like', $like)
                            ->orWhereHas('user', fn($u) => $u->where('username', 'like', $like))
                            ->orWhereHas('parent', function ($p) use ($like) {
                                $p->where('father_name', 'like', $like)
                                    ->orWhere('father_phone', 'like', $like)
                                    ->orWhereHas('user', fn($u) => $u->where('username', 'like', $like));
                            });
                        if ($statusCodes) {
                            $q->orWhereIn('status', $statusCodes);
                        }
                    });
            });
        }

        return $query;
    }

    // --- Relationships ---

    /**
     * Link back to the Student Profile
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    /**
     * 👨‍👦 Direct Parent User Account link via Student and ParentProfile
     * Is se aap enrollment list se seedha parent ka login/auth data (name, username) pull kar sakte hain.
     */
    public function parentUser(): HasOneThrough
    {
        return $this->hasOneThrough(
            User::class,           // 1. Target Model (Jo data hume aakhir me chahiye)
            Student::class,        // 2. Intermediate Model (Jis raste se hum guzrenge)
            'id',                              // 3. Foreign key on 'students' table (enrollments.student_id -> students.id)
            'id',                              // 4. Foreign key on 'users' table (parent_profiles.user_id -> users.id... handles via student's parent relation)
            'student_id',                      // 5. Local key on 'enrollments' table
            'parent_id'                        // 6. Local key on 'students' table ka jo parent_profiles se link hai
        )->join('parent_profiles', 'users.id', '=', 'parent_profiles.user_id');
        // 💡 Pro Tip: Kyunke rasta 3 tables ka hai (Enrollment -> Student -> ParentProfile -> User), 
        // isliye end me join lagana zaroori hai taake data accuracy 100% professional rahe.
    }

// // Controller ke andar list nikalte waqt:
// $enrollments = Enrollment::with(['student.parent.user', 'schoolClass', 'section'])->get();

    /**
     * Link to the Academic Year / Session
     */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    /**
     * Link to the School Class
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /**
     * Link to the Section
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id');
    }

    /**
     * Link to the Group (Optional - Arts, Science, etc.)
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function attendance()
    {
        return $this->hasMany(Attendance::class, 'enrollment_id');
    }

    public function skillMarks()
    {
        return $this->hasMany(StudentSkillMark::class);
    }

    public function result()
    {
        return $this->hasMany(Result::class, 'enrollment_id');
    }
}
