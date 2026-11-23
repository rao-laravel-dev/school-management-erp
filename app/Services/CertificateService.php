<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\LibraryMember;
use App\Models\Result;
use App\Models\SiteSetting;
use App\Models\Student;
use App\Models\StudentFees;
use App\Models\User;
use Carbon\Carbon;

// Certificates: types (built-in + custom), [bracket] placeholders, serial number
class CertificateService
{
    // Khali value print par saaf nazar aaye
    public const BLANK = '________';

    /**
     * Sab types (key => type array). Built-in types + site_settings.certificate_types:
     * ['overrides' => [key => [title, body, active]], 'custom' => [key => [title, prefix, fields, required, body, active]]]
     */
    public static function types(): array
    {
        $saved = SiteSetting::current()->certificate_types ?: [];
        $overrides = $saved['overrides'] ?? [];
        $custom = $saved['custom'] ?? [];

        $types = [];
        foreach (Certificate::TYPES as $key => $t) {
            $o = $overrides[$key] ?? [];
            $types[$key] = [
                'key' => $key,
                'title' => ($o['title'] ?? '') !== '' ? $o['title'] : $t['title'],
                'prefix' => $t['prefix'],
                'fields' => $t['fields'],
                'required' => $t['required'],
                'body' => ($o['body'] ?? '') !== '' ? $o['body'] : $t['body'],
                'active' => (bool) ($o['active'] ?? true),
                'custom' => false,
                'edited' => isset($overrides[$key]), // Certificate Types page: "Edited" badge + Reset button
            ];
        }
        foreach ($custom as $key => $t) {
            $types[$key] = [
                'key' => $key,
                'title' => $t['title'] ?? $key,
                'prefix' => $t['prefix'] ?? 'CRT',
                'fields' => array_values(array_intersect($t['fields'] ?? [], array_keys(Certificate::FIELDS))),
                'required' => array_values(array_intersect($t['required'] ?? [], array_keys(Certificate::FIELDS))),
                'body' => $t['body'] ?? '',
                'active' => (bool) ($t['active'] ?? true),
                'custom' => true,
                'edited' => false,
            ];
        }

        return $types;
    }

    public static function activeTypes(): array
    {
        return array_filter(self::types(), fn ($t) => $t['active']);
    }

    public static function type(string $key): ?array
    {
        return self::types()[$key] ?? null;
    }

    /**
     * [token] => value for one enrollment. $fields = per-certificate inputs (leaving_date, reason ...)
     */
    public static function placeholders(Enrollment $enrollment, array $fields, Carbon $issueDate, string $certificateNo = ''): array
    {
        $student = $enrollment->student;
        $parent = $student ? $student->parent : null;
        $dob = ($student && $student->date_of_birth) ? Carbon::parse($student->date_of_birth) : null;
        $admission = ($student && $student->admission_date) ? Carbon::parse($student->admission_date) : null;

        $gender = $student ? $student->gender : null;
        [$sonDaughter, $hisHer, $heShe, $himHer] = match ($gender) {
            'male' => ['son', 'his', 'he', 'him'],
            'female' => ['daughter', 'her', 'she', 'her'],
            default => ['son/daughter', 'his/her', 'he/she', 'him/her'],
        };

        $blank = fn ($v) => (trim((string) $v) === '') ? self::BLANK : trim((string) $v);

        $tokens = [
            '[student_name]' => $blank($student ? $student->full_name : ''),
            '[name]' => $blank($student ? $student->full_name : ''),
            '[father_name]' => $blank($parent ? $parent->father_name : ''),
            '[mother_name]' => $blank($parent ? $parent->mother_name : ''),
            '[gr_no]' => $blank($student ? $student->admission_no : ''),
            '[admission_no]' => $blank($student ? $student->admission_no : ''),
            '[dob]' => $dob ? $dob->format('d-m-Y') : self::BLANK,
            '[dob_words]' => $dob ? self::dateInWords($dob) : self::BLANK,
            '[admission_date]' => $admission ? $admission->format('d-m-Y') : self::BLANK,
            '[class]' => $blank(optional($enrollment->schoolClass)->name),
            '[section]' => $blank(optional($enrollment->section)->name),
            '[roll_no]' => $blank($enrollment->roll_no),
            '[session]' => $blank(optional($enrollment->academicYear)->name),
            '[son_daughter]' => $sonDaughter,
            '[his_her]' => $hisHer,
            '[he_she]' => $heShe,
            '[him_her]' => $himHer,
            '[His_Her]' => ucfirst($hisHer),
            '[He_She]' => ucfirst($heShe),
            '[school_name]' => $blank(SiteSetting::current()->school_name),
            '[issue_date]' => $issueDate->format('d-m-Y'),
            '[certificate_no]' => $certificateNo !== '' ? $certificateNo : self::BLANK,
        ];

        foreach (Certificate::FIELDS as $key => $meta) {
            $v = $fields[$key] ?? '';
            if ($key === 'leaving_date' && trim((string) $v) !== '') {
                $v = Carbon::parse($v)->format('d-m-Y');
            }
            $tokens['[' . $key . ']'] = $blank($v);
        }

        return $tokens;
    }

    // [token] -> value (strtr: ek hi pass, replaced text dobara replace nahi hota)
    public static function render(string $body, array $tokens): string
    {
        return strtr($body, $tokens);
    }

    /**
     * Agla serial. Sirf DB::transaction ke andar bulao: type+saal ki rows lock hoti hain.
     * @return array [serial, certificate_no]
     */
    public static function nextSerial(string $typeKey, string $prefix, int $year): array
    {
        $serial = (int) Certificate::where('type', $typeKey)->where('serial_year', $year)->lockForUpdate()->max('serial') + 1;

        return [$serial, sprintf('%s-%d-%04d', $prefix, $year, $serial)];
    }

    // ---- Issue rules: a failing check BLOCKS the certificate (T344) ----

    // type key => checks. Not listed (character, appreciation, sports, other custom types) = no block
    public const RULES = [
        'school_leaving' => ['no_dues', 'no_books', 'not_left', 'no_slc'],
        'no_dues' => ['no_dues', 'no_books'],
        'custom_fee_clearance_certificate' => ['no_dues'],
        'bonafide' => ['not_left'],
        'hope' => ['not_left'],
        'provisional' => ['passed'],
        'date_of_birth' => ['has_dob'],
    ];

    /**
     * Messages of the failed checks for this type + enrollment (empty array = OK). Reads only.
     */
    public static function issueBlocks(string $typeKey, Enrollment $enrollment): array
    {
        $checks = self::RULES[$typeKey] ?? [];
        if (!$checks) {
            return [];
        }

        $title = self::type($typeKey)['title'] ?? $typeKey;
        $studentId = (int) $enrollment->student_id;
        $state = self::slcState($studentId);
        $blocks = [];

        foreach ($checks as $check) {
            switch ($check) {
                case 'no_dues':
                    if ($state['unpaid_total'] > 0) {
                        $blocks[] = 'Clear the pending dues first (Rs. ' . number_format($state['unpaid_total']) . ' in ' . $state['unpaid_count'] . ' fee rows) before issuing a ' . $title . '.';
                    }
                    break;
                case 'no_books':
                    $books = self::unreturnedBooks($studentId);
                    if ($books > 0) {
                        $blocks[] = 'Return ' . $books . ' library book(s) first before issuing a ' . $title . '.';
                    }
                    break;
                case 'not_left':
                    if ($state['left']) {
                        $blocks[] = 'This student is already School Left.';
                    }
                    break;
                case 'no_slc':
                    $slc = Certificate::where('student_id', $studentId)
                        ->where('type', 'school_leaving')
                        ->where('status', Certificate::STATUS_ISSUED)
                        ->latest('id')
                        ->first();
                    if ($slc) {
                        $blocks[] = 'An issued ' . $title . ' already exists (' . $slc->certificate_no . '). Cancel it first to issue a new one.';
                    }
                    break;
                case 'passed':
                    $result = self::latestPublishedResult((int) $enrollment->id);
                    if (!$result) {
                        $blocks[] = 'No published result found for this student in this session.';
                    } elseif ($result->status !== 'Pass') {
                        $blocks[] = 'Latest published result (' . (optional($result->exam)->name ?: 'exam') . ') is ' . $result->status . '.';
                    }
                    break;
                case 'has_dob':
                    if (!optional($enrollment->student)->date_of_birth) {
                        $blocks[] = 'Date of birth is missing in the student record.';
                    }
                    break;
            }
        }

        return $blocks;
    }

    // Books still with the student (same status set as LibraryMemberController::removeGuard). No member row = 0
    private static function unreturnedBooks(int $studentId): int
    {
        $member = LibraryMember::where('member_type', 'student')->where('member_id', $studentId)->first();

        return $member ? $member->bookIssues()->whereIn('status', ['issued', 'overdue', 'lost'])->count() : 0;
    }

    // Result of the latest published exam (max exam id with publish_result = 1) for this enrollment, null = none
    private static function latestPublishedResult(int $enrollmentId): ?Result
    {
        $examId = Exam::where('publish_result', 1)->max('id');

        return $examId ? Result::with(['exam', 'grade'])->where('exam_id', $examId)->where('enrollment_id', $enrollmentId)->first() : null;
    }

    // Provisional: Exam / Result text from the latest published result when it is a Pass (null = nothing to fill)
    public static function provisionalFill(Enrollment $enrollment): ?array
    {
        $result = self::latestPublishedResult((int) $enrollment->id);
        if (!$result || $result->status !== 'Pass') {
            return null;
        }
        $grade = optional($result->grade)->grade_name;

        return [
            'exam' => (string) optional($result->exam)->name,
            'result' => 'passed with ' . number_format((float) $result->percentage, 2, '.', '') . '% marks' . ($grade ? ' (Grade ' . $grade . ')' : ''),
        ];
    }

    // ---- School Leaving Certificate: student ko School Left karna / wapas lana ---- // NEW 20-11-26

    /**
     * SLC se pehle ki halat (sirf padhta hai, kuch likhta nahi).
     * active = latest enroll_status 1 wali enrollment (None = passed out / inactive / pending), left = students.status 4,
     * unpaid = student_fees unpaid/partial (Collect Fees wala formula: amount - discount - paid_amount).
     */
    public static function slcState(int $studentId): array
    {
        $student = Student::find($studentId);
        $active = Enrollment::where('student_id', $studentId)
            ->where('enroll_status', 1)
            ->latest('id')
            ->first();

        $unpaid = StudentFees::where('student_id', $studentId)
            ->whereIn('status', ['unpaid', 'partial'])
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount - discount - paid_amount), 0) as total')
            ->first();
        $total = (float) ($unpaid->total ?? 0);

        return [
            'active' => $active,
            'left' => $student && (int) $student->status === Student::STATUS_LEFT,
            'unpaid_count' => $total > 0 ? (int) ($unpaid->cnt ?? 0) : 0,
            'unpaid_total' => $total > 0 ? $total : 0.0,
        ];
    }

    /**
     * Student ko School Left karo aur purani values certificate.fields['status_change'] mein rakho.
     * Sirf DB::transaction ke andar bulao. Student row lock hoti hai (do admin ek saath: sirf ek jeetta hai).
     * Null = kuch nahi badla (already left ya active enrollment nahi).
     */
    public static function markLeft(Certificate $certificate, int $studentId): ?array
    {
        $student = Student::lockForUpdate()->find($studentId);
        if (!$student || (int) $student->status === Student::STATUS_LEFT) {
            return null;
        }
        // Target hamesha active enrollment hai, chahe print ke liye purane session ki row chuni ho
        $enrollment = Enrollment::where('student_id', $studentId)
            ->where('enroll_status', 1)
            ->latest('id')
            ->first();
        if (!$enrollment) {
            return null;
        }

        $user = $student->user;
        $old = [
            'enrollment_id' => $enrollment->id,
            'enroll_status' => (int) $enrollment->enroll_status,
            'student_status' => (int) $student->status,
            'user_id' => $user ? $user->id : null,
            'user_status' => $user ? (int) $user->status : null,
            'at' => now()->toDateTimeString(),
        ];

        $enrollment->update(['enroll_status' => Enrollment::STATUS_LEFT]);
        $student->update(['status' => Student::STATUS_LEFT]);
        if ($user) {
            $user->update(['status' => 0]); // model update: login block + API tokens revoke
        }

        $certificate->update(['fields' => ($certificate->fields ?: []) + ['status_change' => $old]]);

        return $old;
    }

    /**
     * SLC cancel par purani values wapas. Har row tabhi badalti hai jab abhi bhi "left" halat mein ho
     * (beech mein kisi ne kuch badla ho to us par overwrite nahi). Sirf DB::transaction ke andar bulao.
     */
    public static function restoreLeft(Certificate $certificate): bool
    {
        $old = ($certificate->fields ?: [])['status_change'] ?? null;
        if (!$old) {
            return false;
        }

        Enrollment::where('id', $old['enrollment_id'])
            ->where('enroll_status', Enrollment::STATUS_LEFT)
            ->update(['enroll_status' => $old['enroll_status']]);

        $student = Student::where('id', $certificate->student_id)->where('status', Student::STATUS_LEFT)->first();
        if ($student) {
            $student->update(['status' => $old['student_status']]);
        }

        if (!empty($old['user_id'])) {
            $user = User::where('id', $old['user_id'])->where('status', 0)->first();
            if ($user && $old['user_status'] !== null) {
                $user->update(['status' => $old['user_status']]);
            }
        }

        return true;
    }

    // 12-03-2015 -> "Twelfth March Two Thousand Fifteen"
    public static function dateInWords(Carbon $date): string
    {
        return self::ordinalWords($date->day) . ' ' . $date->format('F') . ' ' . self::numberWords($date->year);
    }

    private static function ordinalWords(int $n): string
    {
        $ord = [1 => 'First', 2 => 'Second', 3 => 'Third', 4 => 'Fourth', 5 => 'Fifth', 6 => 'Sixth', 7 => 'Seventh',
            8 => 'Eighth', 9 => 'Ninth', 10 => 'Tenth', 11 => 'Eleventh', 12 => 'Twelfth', 13 => 'Thirteenth',
            14 => 'Fourteenth', 15 => 'Fifteenth', 16 => 'Sixteenth', 17 => 'Seventeenth', 18 => 'Eighteenth',
            19 => 'Nineteenth', 20 => 'Twentieth', 30 => 'Thirtieth'];
        if (isset($ord[$n])) {
            return $ord[$n];
        }

        // 21-29, 31
        return self::numberWords($n - $n % 10) . ' ' . $ord[$n % 10];
    }

    // 0-9999 in words (date ke saal ke liye kaafi)
    private static function numberWords(int $n): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
            'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = [2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty', 6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety'];

        if ($n === 0) {
            return 'Zero';
        }
        $parts = [];
        if ($n >= 1000) {
            $parts[] = $ones[intdiv($n, 1000)] . ' Thousand';
            $n %= 1000;
        }
        if ($n >= 100) {
            $parts[] = $ones[intdiv($n, 100)] . ' Hundred';
            $n %= 100;
        }
        if ($n >= 20) {
            $parts[] = $tens[intdiv($n, 10)] . ($n % 10 ? ' ' . $ones[$n % 10] : '');
        } elseif ($n > 0) {
            $parts[] = $ones[$n];
        }

        return implode(' ', $parts);
    }
}
