<?php

namespace App\Imports;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Group;
use App\Models\ParentProfile;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SiteSetting;
use App\Models\Student;
use App\Models\StudentCategory;
use App\Models\StudentHouse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

// T358 R2: students import on the shared PerRowImport engine (per-row transactions, failed rows, check-only mode).
// Admission No and Roll No are NEVER read from the file: always generated like the admission form (rule 18).
// Imported students are Pending (students.status default 2), no fees / discounts (recurring fees come from Approve).
class StudentsImport extends PerRowImport
{
    protected const DEFAULT_PASSWORD = 'Welcome@123';

    protected ?AcademicYear $year = null;
    protected array $classes = [];     // lower(name) => SchoolClass (active)
    protected array $sections = [];    // lower(name) => Section (active)
    protected array $groups = [];
    protected array $categories = [];
    protected array $houses = [];
    protected array $pivots = [];      // "classId-sectionId" => true (active mapping)
    protected array $fileCnics = [];   // father_cnic => row no that creates the parent (new CNICs only)
    protected array $fileEmails = [];  // guardian_email => row no
    protected array $fileChildren = []; // first|last|dob|cnic => row no
    protected array $fileAdmissionNos = []; // T358 R4: admission_no typed in the file => row no
    protected string $passwordHash = '';
    /**
     * T358 R1: one definition of the student columns (export, template, later the import).
     * key => [heading, required, note, excel column width]
     * The import logic below still reads the old keys until R2.
     */
    public const COLUMNS = [
        'first_name'        => ['First Name', true, 'Text', 16],
        'last_name'         => ['Last Name', true, 'Text', 16],
        'gender'            => ['Gender', true, 'male or female', 10],
        'date_of_birth'     => ['Date of Birth', true, 'YYYY-MM-DD or DD-MM-YYYY', 14],
        'admission_date'    => ['Admission Date', true, 'YYYY-MM-DD or DD-MM-YYYY', 15],
        'class'             => ['Class', true, 'Class name exactly as on the Classes page', 14],
        'section'           => ['Section', true, 'Section name; must be assigned to the class', 10],
        'group'             => ['Group', false, 'Group name (optional)', 12],
        'category'          => ['Category', false, 'Student category name (optional)', 16],
        'house'             => ['House', false, 'House name (optional)', 12],
        'religion'          => ['Religion', false, 'Text (optional)', 12],
        'caste'             => ['Caste', false, 'Text (optional)', 12],
        'blood_group'       => ['Blood Group', false, 'A+ A- B+ B- O+ O- AB+ AB- (optional)', 12],
        'height'            => ['Height', false, 'Text, e.g. 120 cm (optional)', 10],
        'weight'            => ['Weight', false, 'Text, e.g. 25 kg (optional)', 10],
        'measurement_date'  => ['Measurement Date', false, 'YYYY-MM-DD or DD-MM-YYYY (optional)', 16],
        'medical_history'   => ['Medical History', false, 'Text (optional)', 24],
        'father_name'       => ['Father Name', true, 'Text', 20],
        'father_phone'      => ['Father Phone', true, '03XXXXXXXXX', 15],
        'father_cnic'       => ['Father CNIC', true, '12345-1234567-1 (parent login; same CNIC = siblings share one parent)', 18],
        'mother_name'       => ['Mother Name', false, 'Text (optional)', 20],
        'mother_phone'      => ['Mother Phone', false, '03XXXXXXXXX (optional)', 15],
        'mother_cnic'       => ['Mother CNIC', false, '12345-1234567-1 (optional)', 18],
        'is_guardian'       => ['Guardian', true, 'father, mother or other', 12],
        'guardian_name'     => ['Guardian Name', false, 'Required when Guardian is other', 20],
        'guardian_relation' => ['Guardian Relation', false, 'Required when Guardian is other (father/mother: filled automatically)', 16],
        'guardian_phone'    => ['Guardian Phone', false, 'Required when Guardian is other', 15],
        'guardian_email'    => ['Guardian Email', false, 'Optional; second parent login, must not be used by another user', 22],
        'guardian_address'  => ['Guardian Address', false, 'Text (optional)', 25],
    ];

    /**
     * T358 R4: columns of the import template / failed-rows file = optional Admission No + COLUMNS.
     * (COLUMNS stays as is: the export prints Admission No itself before them.)
     * Admission No filled + free = used for an existing student (rule 17); empty = generated.
     */
    public const IMPORT_COLUMNS = [
        'admission_no' => ['Admission No', false, 'Optional. Leave empty to generate. Fill only for an existing student; it must not be used already', 16],
    ] + self::COLUMNS;

    /** Keys written as text so Excel keeps the leading 0 and does not reformat the value. */
    public const TEXT_COLUMNS = [
        'admission_no', 'date_of_birth', 'admission_date', 'measurement_date',
        'father_phone', 'father_cnic', 'mother_phone', 'mother_cnic', 'guardian_phone',
    ];

    protected function requiredColumns(): array
    {
        return array_keys(array_filter(self::COLUMNS, fn($c) => $c[1]));
    }

    // "Guardian *" is read as `guardian` (heading slug), the column key is is_guardian
    protected function headingAliases(): array
    {
        return ['guardian' => 'is_guardian'];
    }

    protected function attributes(): array
    {
        // old: self::COLUMNS (T358 R4: + Admission No)
        return array_map(fn($c) => $c[0], self::IMPORT_COLUMNS);
    }

    protected function label(array $row): string
    {
        return trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) ?: '(no name)';
    }

    protected function beforeRows(): ?string
    {
        $this->year = AcademicYear::where('is_current', 1)->first();
        if (!$this->year) {
            return 'No active Academic Year is configured, cannot import.';
        }

        $byName = fn($q) => $q->where('status', 1)->get()->keyBy(fn($m) => mb_strtolower(trim($m->name)))->all();
        $this->classes    = $byName(SchoolClass::query());
        $this->sections   = $byName(Section::query());
        $this->groups     = $byName(Group::query());
        $this->categories = $byName(StudentCategory::query());
        $this->houses     = $byName(StudentHouse::query());
        foreach (DB::table('school_class_section')->where('status', 1)->get() as $m) {
            $this->pivots[$m->school_class_id . '-' . $m->section_id] = true;
        }
        $this->passwordHash = Hash::make(self::DEFAULT_PASSWORD);

        return null;
    }

    // Trim, formats and defaults (Excel gives numbers for phones / CNICs / dates)
    protected function prepare(array $raw): array
    {
        $row = [];
        // old: array_keys(self::COLUMNS) (T358 R4: + admission_no)
        foreach (array_keys(self::IMPORT_COLUMNS) as $key) {
            $v = isset($raw[$key]) ? $raw[$key] : '';
            $row[$key] = is_string($v) ? trim($v) : $v;
        }

        // free text: numbers from Excel become plain text (admission_no too: 0042 / 42 stays text)
        foreach (['admission_no', 'first_name', 'last_name', 'father_name', 'mother_name', 'guardian_name', 'religion', 'caste', 'height', 'weight'] as $k) {
            $row[$k] = trim((string) $row[$k]);
        }

        $row['gender']      = strtolower((string) $row['gender']);
        $row['is_guardian'] = strtolower((string) $row['is_guardian']);
        $row['blood_group'] = strtoupper(str_replace(' ', '', (string) $row['blood_group']));

        foreach (['date_of_birth', 'admission_date', 'measurement_date'] as $k) {
            $row[$k] = $this->normalizeDate($row[$k]);
        }
        foreach (['father_phone', 'mother_phone', 'guardian_phone'] as $k) {
            $row[$k] = $this->normalizePhone($row[$k]);
        }
        foreach (['father_cnic', 'mother_cnic'] as $k) {
            $row[$k] = $this->normalizeCnic($row[$k]);
        }
        $row['guardian_email'] = strtolower((string) $row['guardian_email']);

        // father / mother guardian: filled from the father / mother columns (same as the form JS)
        if ($row['is_guardian'] === 'father') {
            $row['guardian_name'] = $row['father_name'];
            $row['guardian_phone'] = $row['father_phone'];
            $row['guardian_relation'] = 'Father';
        } elseif ($row['is_guardian'] === 'mother') {
            $row['guardian_name'] = $row['mother_name'];
            $row['guardian_phone'] = $row['mother_phone'];
            $row['guardian_relation'] = 'Mother';
        }

        return $row;
    }

    // mirrors StoreStudentRequest (minus files, passwords, discounts)
    protected function rules(): array
    {
        $phone = 'regex:/^(03|923|\+923)[0-9]{9}$/';
        $cnic  = 'regex:/^\d{5}-\d{7}-\d$/';

        return [
            'admission_no'      => 'nullable|string|max:50', // same as StoreStudentRequest
            'first_name'        => 'required|string|max:255',
            'last_name'         => 'required|string|max:255',
            'gender'            => 'required|in:male,female',
            'date_of_birth'     => 'required|date_format:Y-m-d',
            'admission_date'    => 'required|date_format:Y-m-d',
            'class'             => 'required',
            'section'           => 'required',
            'religion'          => 'nullable|string|max:100',
            'caste'             => 'nullable|string|max:100',
            'blood_group'       => 'nullable|in:A+,A-,B+,B-,O+,O-,AB+,AB-',
            'height'            => 'nullable|string|max:50',
            'weight'            => 'nullable|string|max:50',
            'measurement_date'  => 'nullable|date_format:Y-m-d',
            'medical_history'   => 'nullable|string',
            'father_name'       => 'required|string|max:255',
            'father_phone'      => ['required', $phone],
            'father_cnic'       => ['required', $cnic],
            'mother_name'       => 'nullable|string|max:255',
            'mother_phone'      => ['nullable', $phone],
            'mother_cnic'       => ['nullable', $cnic],
            'is_guardian'       => 'required|in:father,mother,other',
            'guardian_name'     => 'nullable|string|max:255|required_if:is_guardian,other',
            'guardian_relation' => 'nullable|string|max:100|required_if:is_guardian,other',
            'guardian_phone'    => ['nullable', $phone, 'required_if:is_guardian,other'],
            'guardian_email'    => 'nullable|email|max:255',
            'guardian_address'  => 'nullable|string|max:500',
        ];
    }

    protected function rowChecks(array $row, int $rowNo): array
    {
        $errors = [];

        // class / section / group / category / house by name (active only), section must be assigned to the class
        $class = $row['class'] !== '' ? ($this->classes[mb_strtolower((string) $row['class'])] ?? null) : null;
        if ($row['class'] !== '' && !$class) $errors[] = "Class '{$row['class']}' not found";

        $section = $row['section'] !== '' ? ($this->sections[mb_strtolower((string) $row['section'])] ?? null) : null;
        if ($row['section'] !== '' && !$section) $errors[] = "Section '{$row['section']}' not found";

        if ($class && $section) {
            if (empty($this->pivots[$class->id . '-' . $section->id])) {
                $errors[] = "Section '{$row['section']}' is not assigned to class '{$row['class']}'";
            } else {
                try {
                    Enrollment::rollPrefix($this->year, $class, $section); // class code / section letter must be able to make a roll no
                } catch (\Exception $e) {
                    $errors[] = $e->getMessage();
                }
            }
        }

        if ($row['group'] !== '' && !isset($this->groups[mb_strtolower((string) $row['group'])])) {
            $errors[] = "Group '{$row['group']}' not found";
        } elseif ($row['group'] !== '' && $class && $section) {
            // T358 R4: grouped class whose section has no default group: the sheet group must be one of the class groups.
            // (With a section default the sheet group is ignored, see persist(); a class without groups ignores it too.)
            $classGroupIds = SchoolClass::classGroupIds($class->id);
            if ($classGroupIds && !SchoolClass::sectionDefaultGroupId($class->id, $section->id)
                && !in_array((int) $this->groups[mb_strtolower((string) $row['group'])]->id, $classGroupIds, true)) {
                $errors[] = "Group '{$row['group']}' is not a group of class '{$row['class']}'";
            }
        }

        // T358 R4: Admission No from the file (existing student): must be free (same check as StoreStudent) and unique in the file
        if ($row['admission_no'] !== '') {
            $adm = $row['admission_no'];
            if (Student::withTrashed()->where('admission_no', $adm)->exists() || User::where('username', $adm)->exists()) {
                $errors[] = "Admission No '{$adm}' already exists";
            } elseif (isset($this->fileAdmissionNos[$adm])) {
                $errors[] = "Admission No '{$adm}' is also used on row {$this->fileAdmissionNos[$adm]} of this file";
            } elseif ($next = $this->nextIfAheadOfSequence($adm)) {
                // T384: a typed number in the generated format must not be ahead of the sequence (it would make the next generated number jump)
                $errors[] = "Admission No '{$adm}' is ahead of the generated sequence (next is {$next}). Leave it blank to generate, or type the old school's number";
            }
        }
        if ($row['category'] !== '' && !isset($this->categories[mb_strtolower((string) $row['category'])])) $errors[] = "Category '{$row['category']}' not found";
        if ($row['house'] !== '' && !isset($this->houses[mb_strtolower((string) $row['house'])])) $errors[] = "House '{$row['house']}' not found";

        // guardian father / mother needs that parent's name + phone
        if ($row['is_guardian'] === 'mother' && ($row['mother_name'] === '' || $row['mother_phone'] === '')) {
            $errors[] = 'Guardian is mother but Mother Name / Mother Phone is empty';
        }

        // parent: existing CNIC = sibling (linked); a new CNIC must not be a login of another user
        $cnic = $row['father_cnic'];
        if ($cnic !== '' && preg_match('/^\d{5}-\d{7}-\d$/', $cnic)) {
            $parentExists = ParentProfile::where('father_cnic', $cnic)->exists();
            if (!$parentExists && !isset($this->fileCnics[$cnic])) {
                if (User::where('username', $cnic)->exists()) {
                    $errors[] = 'Father CNIC is already used as a login by another user';
                }
                $email = $row['guardian_email'];
                if ($email !== '') {
                    if (User::where('email', $email)->exists()) {
                        $errors[] = "Guardian email '{$email}' is already used by another user";
                    } elseif (isset($this->fileEmails[$email])) {
                        $errors[] = "Guardian email '{$email}' is also used on row {$this->fileEmails[$email]} of this file";
                    }
                }
            }

            // possible duplicate: same first name + last name + date of birth + father CNIC (DB or earlier in the file)
            if ($row['first_name'] !== '' && $row['last_name'] !== '' && $row['date_of_birth'] !== '') {
                $existing = Student::withTrashed()
                    ->where('first_name', $row['first_name'])->where('last_name', $row['last_name'])
                    ->whereDate('date_of_birth', $row['date_of_birth'])
                    ->whereHas('parent', fn($q) => $q->where('father_cnic', $cnic))
                    ->first();
                $key = mb_strtolower($row['first_name'] . '|' . $row['last_name'] . '|' . $row['date_of_birth'] . '|' . $cnic);
                if ($existing) {
                    $errors[] = "Possible duplicate: student already exists ({$existing->admission_no})";
                } elseif (isset($this->fileChildren[$key])) {
                    $errors[] = "Possible duplicate of row {$this->fileChildren[$key]} in this file";
                }
            }
        }

        return $errors;
    }

    protected function accept(array $row, int $rowNo): void
    {
        if ($row['admission_no'] !== '') {
            $this->fileAdmissionNos[$row['admission_no']] = $rowNo; // T358 R4
        }
        $cnic = $row['father_cnic'];
        if (!ParentProfile::where('father_cnic', $cnic)->exists() && !isset($this->fileCnics[$cnic])) {
            $this->fileCnics[$cnic] = $rowNo;
            if ($row['guardian_email'] !== '') {
                $this->fileEmails[$row['guardian_email']] = $rowNo;
            }
        }
        $this->fileChildren[mb_strtolower($row['first_name'] . '|' . $row['last_name'] . '|' . $row['date_of_birth'] . '|' . $cnic)] = $rowNo;
    }

    // Same steps as StudentController::StoreStudent (no photos, no one-time fees, no discounts)
    protected function persist(array $row): string
    {
        $class   = $this->classes[mb_strtolower((string) $row['class'])];
        $section = $this->sections[mb_strtolower((string) $row['section'])];
        $group    = $row['group'] !== '' ? $this->groups[mb_strtolower((string) $row['group'])] : null;
        $category = $row['category'] !== '' ? $this->categories[mb_strtolower((string) $row['category'])] : null;
        $house    = $row['house'] !== '' ? $this->houses[mb_strtolower((string) $row['house'])] : null;

        // 1. Parent: found by father CNIC = sibling (linked, parent columns unchanged), else created
        $note = '';
        $parent = ParentProfile::where('father_cnic', $row['father_cnic'])->first();
        if ($parent) {
            $note = ', linked to existing parent ' . $parent->father_name;
        } else {
            if (User::where('username', $row['father_cnic'])->exists()) {
                throw new \Exception('Father CNIC is already used as a login by another user.');
            }
            $parentUser = User::create([
                'name'     => $row['father_name'],
                'username' => $row['father_cnic'],
                'email'    => $row['guardian_email'] !== '' ? $row['guardian_email'] : null,
                'password' => $this->passwordHash,
                'role_id'  => 7,
                'status'   => 2,
            ]);
            $parentUser->assignRole('parent');

            $parent = ParentProfile::create([
                'user_id'           => $parentUser->id,
                'father_name'       => $row['father_name'],
                'father_phone'      => $row['father_phone'],
                'mother_name'       => $row['mother_name'] ?: null,
                'mother_phone'      => $row['mother_phone'] ?: null,
                'is_guardian'       => $row['is_guardian'],
                'guardian_name'     => $row['guardian_name'],
                'guardian_relation' => $row['guardian_relation'],
                'guardian_phone'    => $row['guardian_phone'],
                'guardian_email'    => $row['guardian_email'] ?: null,
                'guardian_address'  => $row['guardian_address'] ?: null,
                'father_cnic'       => $row['father_cnic'],
                'mother_cnic'       => $row['mother_cnic'] ?: null,
            ]);
        }

        // 2. Admission No: typed in the file (existing student, checked again here) or generated {prefix}-{year}-{0001}, retry until free
        if ($row['admission_no'] !== '') {
            $admissionNo = $row['admission_no'];
            if (Student::withTrashed()->where('admission_no', $admissionNo)->exists() || User::where('username', $admissionNo)->exists()) {
                throw new \Exception("Admission No '{$admissionNo}' already exists.");
            }
        } else {
            [$prefix, $yearPart, $maxSeq] = $this->buildAdmissionSequence($this->year->name);
            $increment = $maxSeq + 1;
            do {
                $admissionNo = $prefix . '-' . $yearPart . '-' . str_pad($increment, 4, '0', STR_PAD_LEFT);
                $taken = User::where('username', $admissionNo)->exists() || Student::where('admission_no', $admissionNo)->exists();
                if ($taken) $increment++;
            } while ($taken);
        }

        // 3. Roll No: always generated (same rule as the admission form), school-wide unique per session
        $rollNo = Enrollment::nextRollNo($this->year, $class, $section);
        while (Enrollment::withTrashed()->where('academic_year_id', $this->year->id)->where('roll_no', $rollNo)->exists()) {
            $rollNo = Enrollment::nextRollNo($this->year, $class, $section, (int) substr($rollNo, 5));
        }

        // 4. Student login + Student + Enrollment (Pending, like the form)
        $studentUser = User::create([
            'name'     => $row['first_name'] . ' ' . $row['last_name'],
            'username' => $admissionNo,
            'email'    => null,
            'password' => $this->passwordHash,
            'role_id'  => 8,
            'status'   => 2,
        ]);
        $studentUser->assignRole('student');

        $student = Student::create([
            'user_id'          => $studentUser->id,
            'parent_id'        => $parent->id,
            'admission_no'     => $admissionNo,
            'roll_number'      => $rollNo,
            'first_name'       => $row['first_name'],
            'last_name'        => $row['last_name'],
            'gender'           => $row['gender'],
            'date_of_birth'    => $row['date_of_birth'],
            'admission_date'   => $row['admission_date'],
            'category_id'      => $category ? $category->id : null,
            'house_id'         => $house ? $house->id : null,
            'religion'         => $row['religion'] ?: null,
            'caste'            => $row['caste'] ?: null,
            'blood_group'      => $row['blood_group'] ?: null,
            'height'           => $row['height'] ?: null,
            'weight'           => $row['weight'] ?: null,
            'measurement_date' => $row['measurement_date'] ?: null,
            'medical_history'  => $row['medical_history'] ?: null,
        ]);

        // T358 R4: group resolved once so the report can say when the sheet group was replaced by the section default
        $sectionDefaultId = SchoolClass::sectionDefaultGroupId($class->id, $section->id);
        // T372: grouped class (2+ groups) mein section ka default group pehle (sheet ka Group ignore), default na ho to sheet ka Group; single-group / no-group class = NULL
        $groupId = SchoolClass::classGroupIds($class->id) ? ($sectionDefaultId ?: ($group ? $group->id : null)) : null;

        Enrollment::create([
            'student_id'       => $student->id,
            'academic_year_id' => $this->year->id,
            'class_id'         => $class->id,
            'section_id'       => $section->id,
            // old: SchoolClass::classGroupIds(...) ? (sectionDefaultGroupId(...) ?: (...)) : null inline
            'group_id'         => $groupId,
            'roll_no'          => $rollNo,
            'enroll_status'    => 1,
        ]);

        if ($sectionDefaultId && $group && (int) $group->id !== $sectionDefaultId) {
            $defaultName = \App\Models\Group::where('id', $sectionDefaultId)->value('name');
            $note .= ", group set to section default ({$defaultName})";
        }

        return "Imported as {$admissionNo}, roll {$rollNo}{$note}";
    }

    // same as StudentController::buildAdmissionSequence (private copy, same convention as before)
    private function buildAdmissionSequence(string $sessionName): array
    {
        // T384: lockForUpdate (persist() runs inside a transaction: per row, or one for the whole file in all-or-nothing mode)
        // old: $siteSetting = SiteSetting::first();
        $siteSetting = SiteSetting::lockForUpdate()->first();
        $prefix = $siteSetting->admission_prefix ?? 'SCH';
        $yearPart = explode('-', trim($sessionName))[0]; // "2026-2027" -> "2026"

        // old: $maxSeq = Student::withTrashed()->where('admission_no', 'like', $prefix . '-' . $yearPart . '-%')
        $maxSeq = Student::withTrashed()->where('admission_no', 'like', $prefix . '-' . $yearPart . '-%')
            ->lockForUpdate()
            ->selectRaw("MAX(CAST(SUBSTRING_INDEX(admission_no, '-', -1) AS UNSIGNED)) as max_seq")
            ->value('max_seq') ?? 0;

        return [$prefix, $yearPart, (int) $maxSeq];
    }

    // T384: typed Admission No in the generated format {prefix}-{year}-{digits} (any case, any digits) whose serial is above
    // MAX + 1 => returns the next valid number (for the message), else null. Read-only (no lock), other formats are not checked.
    private function nextIfAheadOfSequence(string $adm): ?string
    {
        $prefix = optional(SiteSetting::first())->admission_prefix ?? 'SCH';
        $yearPart = explode('-', trim($this->year->name))[0];
        if (!preg_match('/^' . preg_quote($prefix, '/') . '-' . preg_quote($yearPart, '/') . '-(\d+)$/i', trim($adm), $m)) {
            return null;
        }
        $maxSeq = (int) Student::withTrashed()->where('admission_no', 'like', $prefix . '-' . $yearPart . '-%')
            ->selectRaw("MAX(CAST(SUBSTRING_INDEX(admission_no, '-', -1) AS UNSIGNED)) as max_seq")
            ->value('max_seq');
        if ((int) $m[1] <= $maxSeq + 1) {
            return null;
        }
        return $prefix . '-' . $yearPart . '-' . str_pad($maxSeq + 1, 4, '0', STR_PAD_LEFT);
    }

    // YYYY-MM-DD, DD-MM-YYYY, DD/MM/YYYY or a real Excel date (number) -> YYYY-MM-DD; anything else is returned as it is (validation fails)
    private function normalizeDate($v): string
    {
        if ($v === '' || $v === null) return '';
        if (is_numeric($v) && !preg_match('/^\d{4}$/', (string) $v) && (float) $v > 1000) {
            return ExcelDate::excelToDateTimeObject((float) $v)->format('Y-m-d');
        }
        $v = trim((string) $v);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $v, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : $v;
        }
        // old: '/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/' (mixed 17/05-2019 was silently accepted); same separator twice now
        if (preg_match('/^(\d{1,2})([-\/])(\d{1,2})\2(\d{4})$/', $v, $m)) {
            return checkdate((int) $m[3], (int) $m[1], (int) $m[4]) ? sprintf('%04d-%02d-%02d', $m[4], $m[3], $m[1]) : $v;
        }
        return $v;
    }

    // Excel drops the leading 0 of a numeric phone: 3001234567 -> 03001234567
    private function normalizePhone($v): string
    {
        $v = preg_replace('/[\s-]/', '', trim((string) $v));
        if ($v !== '' && preg_match('/^3[0-9]{9}$/', $v)) {
            return '0' . $v;
        }
        return $v;
    }

    // 13 digits -> 12345-1234567-1
    private function normalizeCnic($v): string
    {
        $v = trim((string) $v);
        if (preg_match('/^\d{13}$/', $v)) {
            return substr($v, 0, 5) . '-' . substr($v, 5, 7) . '-' . substr($v, 12, 1);
        }
        return $v;
    }
}

// ---- old StudentsImport (whole-file reject, admission_no read from the file, 25 old columns) kept for reference ----
// class StudentsImport implements ToCollection, WithHeadingRow
// {
//     /** @var string[] Human-readable "Row X: reason" error list. Empty = success. */
//     protected array $errors = [];
//
//     /** @var int Number of students actually inserted (0 if any errors occurred). */
//     protected int $importedCount = 0;
//
//     protected const DEFAULT_PASSWORD = 'Welcome@123';
//
//     /**
//      * T358 R1: one definition of the student columns (export, template, later the import).
//      * key => [heading, required, note, excel column width]
//      * The import logic below still reads the old keys until R2.
//      */
//     public const COLUMNS = [
//         'first_name'        => ['First Name', true, 'Text', 16],
//         'last_name'         => ['Last Name', true, 'Text', 16],
//         'gender'            => ['Gender', true, 'male or female', 10],
//         'date_of_birth'     => ['Date of Birth', true, 'YYYY-MM-DD or DD-MM-YYYY', 14],
//         'admission_date'    => ['Admission Date', true, 'YYYY-MM-DD or DD-MM-YYYY', 15],
//         'class'             => ['Class', true, 'Class name exactly as on the Classes page', 14],
//         'section'           => ['Section', true, 'Section name; must be assigned to the class', 10],
//         'group'             => ['Group', false, 'Group name (optional)', 12],
//         'category'          => ['Category', false, 'Student category name (optional)', 16],
//         'house'             => ['House', false, 'House name (optional)', 12],
//         'religion'          => ['Religion', false, 'Text (optional)', 12],
//         'caste'             => ['Caste', false, 'Text (optional)', 12],
//         'blood_group'       => ['Blood Group', false, 'A+ A- B+ B- O+ O- AB+ AB- (optional)', 12],
//         'height'            => ['Height', false, 'Text, e.g. 120 cm (optional)', 10],
//         'weight'            => ['Weight', false, 'Text, e.g. 25 kg (optional)', 10],
//         'measurement_date'  => ['Measurement Date', false, 'YYYY-MM-DD or DD-MM-YYYY (optional)', 16],
//         'medical_history'   => ['Medical History', false, 'Text (optional)', 24],
//         'father_name'       => ['Father Name', true, 'Text', 20],
//         'father_phone'      => ['Father Phone', true, '03XXXXXXXXX', 15],
//         'father_cnic'       => ['Father CNIC', true, '12345-1234567-1 (parent login; same CNIC = siblings share one parent)', 18],
//         'mother_name'       => ['Mother Name', false, 'Text (optional)', 20],
//         'mother_phone'      => ['Mother Phone', false, '03XXXXXXXXX (optional)', 15],
//         'mother_cnic'       => ['Mother CNIC', false, '12345-1234567-1 (optional)', 18],
//         'is_guardian'       => ['Guardian', true, 'father, mother or other', 12],
//         'guardian_name'     => ['Guardian Name', false, 'Required when Guardian is other', 20],
//         'guardian_relation' => ['Guardian Relation', false, 'Required when Guardian is other (father/mother: filled automatically)', 16],
//         'guardian_phone'    => ['Guardian Phone', false, 'Required when Guardian is other', 15],
//         'guardian_email'    => ['Guardian Email', false, 'Optional; second parent login, must not be used by another user', 22],
//         'guardian_address'  => ['Guardian Address', false, 'Text (optional)', 25],
//     ];
//
//     /** Keys written as text so Excel keeps the leading 0 and does not reformat the value. */
//     public const TEXT_COLUMNS = [
//         'date_of_birth', 'admission_date', 'measurement_date',
//         'father_phone', 'father_cnic', 'mother_phone', 'mother_cnic', 'guardian_phone',
//     ];
//
//     public function collection(Collection $rows)
//     {
//         // Drop fully blank rows (e.g. trailing empty rows in the sheet)
//         $rows = $rows->filter(fn($row) => collect($row)->filter(fn($v) => trim((string) $v) !== '')->isNotEmpty())->values();
//
//         if ($rows->isEmpty()) {
//             $this->errors[] = 'The uploaded file has no data rows.';
//             return;
//         }
//
//         $activeYear = AcademicYear::where('is_current', 1)->first();
//         if (!$activeYear) {
//             $this->errors[] = 'No active Academic Year is configured — cannot import.';
//             return;
//         }
//
//         $admissionNosSeen = []; // admission_no => first row number it appeared on
//         $validatedRows = [];
//
//         foreach ($rows as $index => $row) {
//             $rowNum = $index + 2; // +1 for 0-index, +1 for the header row
//             $rowErrors = [];
//
//             $admissionNo      = trim((string) ($row['admission_no'] ?? ''));
//             $className        = trim((string) ($row['class_name'] ?? ''));
//             $sectionName      = trim((string) ($row['section_name'] ?? ''));
//             $groupName        = trim((string) ($row['group_name'] ?? ''));
//             $firstName        = trim((string) ($row['first_name'] ?? ''));
//             $lastName         = trim((string) ($row['last_name'] ?? ''));
//             $gender           = strtolower(trim((string) ($row['gender'] ?? '')));
//             $dob              = trim((string) ($row['date_of_birth'] ?? ''));
//             $admissionDate    = trim((string) ($row['admission_date'] ?? ''));
//             $categoryName     = trim((string) ($row['category_name'] ?? ''));
//             $religion         = trim((string) ($row['religion'] ?? ''));
//             $caste            = trim((string) ($row['caste'] ?? ''));
//             $bloodGroup       = trim((string) ($row['blood_group'] ?? ''));
//             $houseName        = trim((string) ($row['house_name'] ?? ''));
//             $fatherName       = trim((string) ($row['father_name'] ?? ''));
//             $fatherPhone      = trim((string) ($row['father_phone'] ?? ''));
//             $fatherCnic       = trim((string) ($row['father_cnic'] ?? ''));
//             $motherName       = trim((string) ($row['mother_name'] ?? ''));
//             $motherPhone      = trim((string) ($row['mother_phone'] ?? ''));
//             $motherCnic       = trim((string) ($row['mother_cnic'] ?? ''));
//             $guardianRelation = strtolower(trim((string) ($row['guardian_relation'] ?? '')));
//             $guardianName     = trim((string) ($row['guardian_name'] ?? ''));
//             $guardianPhone    = trim((string) ($row['guardian_phone'] ?? ''));
//             $guardianEmail    = trim((string) ($row['guardian_email'] ?? ''));
//             $guardianAddress  = trim((string) ($row['guardian_address'] ?? ''));
//
//             // ---- Required fields ----
//             if ($admissionNo === '') $rowErrors[] = 'admission_no is required';
//             if ($className === '') $rowErrors[] = 'class_name is required';
//             if ($sectionName === '') $rowErrors[] = 'section_name is required';
//             if ($firstName === '') $rowErrors[] = 'first_name is required';
//             if ($lastName === '') $rowErrors[] = 'last_name is required';
//             if (!in_array($gender, ['male', 'female'], true)) $rowErrors[] = 'gender must be male or female';
//             if (!$this->isValidDate($dob)) $rowErrors[] = 'date_of_birth must be a valid date in YYYY-MM-DD format';
//             if (!$this->isValidDate($admissionDate)) $rowErrors[] = 'admission_date must be a valid date in YYYY-MM-DD format';
//             if ($fatherName === '') $rowErrors[] = 'father_name is required';
//             if (!preg_match('/^(03|923|\+923)[0-9]{9}$/', $fatherPhone)) $rowErrors[] = 'father_phone format is invalid (expected 03XXXXXXXXX)';
//             if (!preg_match('/^\d{5}-\d{7}-\d{1}$/', $fatherCnic)) $rowErrors[] = 'father_cnic format is invalid (expected 42101-1234567-8)';
//             if (!in_array($guardianRelation, ['father', 'mother', 'other'], true)) $rowErrors[] = 'guardian_relation must be father, mother or other';
//             if ($guardianRelation === 'other') {
//                 if ($guardianName === '') $rowErrors[] = 'guardian_name is required when guardian_relation is other';
//                 if ($guardianPhone === '') $rowErrors[] = 'guardian_phone is required when guardian_relation is other';
//             }
//
//             // ---- admission_no duplicate checks (within file AND in DB) ----
//             if ($admissionNo !== '') {
//                 if (isset($admissionNosSeen[$admissionNo])) {
//                     $rowErrors[] = "admission_no '{$admissionNo}' is duplicated in this file (first seen on row {$admissionNosSeen[$admissionNo]})";
//                 } else {
//                     $admissionNosSeen[$admissionNo] = $rowNum;
//                 }
//                 if (Student::where('admission_no', $admissionNo)->exists() || User::where('username', $admissionNo)->exists()) {
//                     $rowErrors[] = "admission_no '{$admissionNo}' already exists in the system";
//                 }
//             }
//
//             // ---- Class / Section / Group / Category / House lookups ----
//             $classModel = $className !== '' ? SchoolClass::where('name', $className)->first() : null;
//             if ($className !== '' && !$classModel) $rowErrors[] = "class_name '{$className}' not found";
//
//             $sectionModel = $sectionName !== '' ? Section::where('name', $sectionName)->first() : null;
//             if ($sectionName !== '' && !$sectionModel) $rowErrors[] = "section_name '{$sectionName}' not found";
//
//             if ($classModel && $sectionModel) {
//                 $pivotOk = SchoolClassSection::where('school_class_id', $classModel->id)
//                     ->where('section_id', $sectionModel->id)
//                     ->where('status', 1)
//                     ->exists();
//                 if (!$pivotOk) {
//                     $rowErrors[] = "section '{$sectionName}' is not assigned to class '{$className}'";
//                 }
//             }
//
//             $groupModel = null;
//             if ($groupName !== '') {
//                 $groupModel = Group::where('name', $groupName)->first();
//                 if (!$groupModel) $rowErrors[] = "group_name '{$groupName}' not found";
//             }
//
//             $categoryModel = null;
//             if ($categoryName !== '') {
//                 $categoryModel = StudentCategory::where('name', $categoryName)->first();
//                 if (!$categoryModel) $rowErrors[] = "category_name '{$categoryName}' not found";
//             }
//
//             $houseModel = null;
//             if ($houseName !== '') {
//                 $houseModel = StudentHouse::where('name', $houseName)->first();
//                 if (!$houseModel) $rowErrors[] = "house_name '{$houseName}' not found";
//             }
//
//             if (!empty($rowErrors)) {
//                 $this->errors[] = "Row {$rowNum}: " . implode('; ', $rowErrors);
//                 continue;
//             }
//
//             $validatedRows[] = [
//                 'row_num'           => $rowNum,
//                 'admission_no'      => $admissionNo,
//                 'class'             => $classModel,
//                 'section'           => $sectionModel,
//                 'group'             => $groupModel,
//                 'category'          => $categoryModel,
//                 'house'             => $houseModel,
//                 'first_name'        => $firstName,
//                 'last_name'         => $lastName,
//                 'gender'            => $gender,
//                 'date_of_birth'     => $dob,
//                 'admission_date'    => $admissionDate,
//                 'religion'          => $religion ?: null,
//                 'caste'             => $caste ?: null,
//                 'blood_group'       => $bloodGroup ?: null,
//                 'father_name'       => $fatherName,
//                 'father_phone'      => $fatherPhone,
//                 'father_cnic'       => $fatherCnic,
//                 'mother_name'       => $motherName ?: null,
//                 'mother_phone'      => $motherPhone ?: null,
//                 'mother_cnic'       => $motherCnic ?: null,
//                 'guardian_relation' => $guardianRelation,
//                 'guardian_name'     => $guardianName ?: null,
//                 'guardian_phone'    => $guardianPhone ?: null,
//                 'guardian_email'    => $guardianEmail ?: null,
//                 'guardian_address'  => $guardianAddress ?: null,
//             ];
//         }
//
//         // Whole-file-reject: any error anywhere means nothing gets inserted
//         if (!empty($this->errors)) {
//             return;
//         }
//
//         DB::transaction(function () use ($validatedRows, $activeYear) {
//             $defaultPassword = Hash::make(self::DEFAULT_PASSWORD);
//             $parentProfilesInBatch = []; // father_cnic => ParentProfile (so siblings in the same file share one parent)
//
//             foreach ($validatedRows as $data) {
//                 // ---- Parent / Guardian (reuse if sibling, else create) ----
//                 $fatherCnic = $data['father_cnic'];
//
//                 if (isset($parentProfilesInBatch[$fatherCnic])) {
//                     $parentProfile = $parentProfilesInBatch[$fatherCnic];
//                 } else {
//                     $parentProfile = ParentProfile::where('father_cnic', $fatherCnic)->first();
//
//                     if (!$parentProfile) {
//                         $parentUser = User::create([
//                             'name'     => $data['father_name'],
//                             'username' => $fatherCnic,
//                             'email'    => $data['guardian_email'],
//                             'password' => $defaultPassword,
//                             'role_id'  => 7,
//                             'status'   => 2,
//                         ]);
//                         $parentUser->assignRole('parent');
//
//                         $parentProfile = ParentProfile::create([
//                             'user_id'           => $parentUser->id,
//                             'father_name'       => $data['father_name'],
//                             'father_phone'      => $data['father_phone'],
//                             'mother_name'       => $data['mother_name'],
//                             'mother_phone'      => $data['mother_phone'],
//                             'is_guardian'       => $data['guardian_relation'],
//                             'guardian_name'     => $data['guardian_name'],
//                             'guardian_relation' => $data['guardian_relation'],
//                             'guardian_phone'    => $data['guardian_phone'],
//                             'guardian_email'    => $data['guardian_email'],
//                             'guardian_address'  => $data['guardian_address'],
//                             'father_cnic'       => $fatherCnic,
//                             'mother_cnic'       => $data['mother_cnic'],
//                         ]);
//                     }
//
//                     $parentProfilesInBatch[$fatherCnic] = $parentProfile;
//                 }
//
//                 // ---- Roll No (auto-generated, same sequence logic as StoreStudent) ----
//                 [$classCode, $sectionChar, $groupCode, $rollMaxSeq] = $this->buildRollSequence(
//                     $data['class'], $data['section'], $data['group'], $activeYear->id
//                 );
//                 $seqStr = str_pad($rollMaxSeq + 1, 2, '0', STR_PAD_LEFT);
//                 $rollNo = $groupCode
//                     ? "{$classCode}-{$groupCode}-{$sectionChar}-{$seqStr}"
//                     : "{$classCode}-{$sectionChar}-{$seqStr}";
//
//                 // ---- Student User + Student record ----
//                 $studentUser = User::create([
//                     'name'     => $data['first_name'] . ' ' . $data['last_name'],
//                     'username' => $data['admission_no'],
//                     'email'    => null,
//                     'password' => $defaultPassword,
//                     'role_id'  => 8,
//                     'status'   => 2,
//                 ]);
//                 $studentUser->assignRole('student');
//
//                 $student = Student::create([
//                     'user_id'        => $studentUser->id,
//                     'parent_id'      => $parentProfile->id,
//                     'admission_no'   => $data['admission_no'],
//                     'roll_number'    => $rollNo,
//                     'first_name'     => $data['first_name'],
//                     'last_name'      => $data['last_name'],
//                     'gender'         => $data['gender'],
//                     'date_of_birth'  => $data['date_of_birth'],
//                     'admission_date' => $data['admission_date'],
//                     'category_id'    => $data['category']?->id,
//                     'house_id'       => $data['house']?->id,
//                     'religion'       => $data['religion'],
//                     'caste'          => $data['caste'],
//                     'blood_group'    => $data['blood_group'],
//                 ]);
//
//                 Enrollment::create([
//                     'student_id'       => $student->id,
//                     'academic_year_id' => $activeYear->id,
//                     'class_id'         => $data['class']->id,
//                     'section_id'       => $data['section']->id,
//                     'group_id'         => $data['group']?->id,
//                     'roll_no'          => $rollNo,
//                     'enroll_status'    => 1,
//                 ]);
//
//                 $this->importedCount++;
//             }
//         });
//     }
//
//     /**
//      * Same sequence-generation logic as StudentController::buildRollSequence(),
//      * duplicated here per project convention (see ParentsController note on
//      * not sharing traits between controllers/import classes).
//      */
//     private function buildRollSequence($classModel, $sectionModel, $groupModel, $academicYearId): array
//     {
//         $classCode = preg_replace('/[^A-Z0-9]/', '', strtoupper($classModel->roll_code));
//         $sectionChar = strtoupper(substr(trim($sectionModel->name), 0, 1));
//         $groupCode = $groupModel ? strtoupper(trim($groupModel->group_code ?? $groupModel->name)) : null;
//
//         $pattern = $groupCode
//             ? $classCode . '-' . $groupCode . '-' . $sectionChar . '-%'
//             : $classCode . '-' . $sectionChar . '-%';
//
//         $maxSeq = Enrollment::where('class_id', $classModel->id)
//             ->where('section_id', $sectionModel->id)
//             ->where('academic_year_id', $academicYearId)
//             ->where('roll_no', 'like', $pattern)
//             ->selectRaw("MAX(CAST(SUBSTRING_INDEX(roll_no, '-', -1) AS UNSIGNED)) as max_seq")
//             ->value('max_seq') ?? 0;
//
//         return [$classCode, $sectionChar, $groupCode, $maxSeq];
//     }
//
//     private function isValidDate(string $date): bool
//     {
//         if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
//             return false;
//         }
//         [$y, $m, $d] = explode('-', $date);
//         return checkdate((int) $m, (int) $d, (int) $y);
//     }
//
//     public function getErrors(): array
//     {
//         return $this->errors;
//     }
//
//     public function getImportedCount(): int
//     {
//         return $this->importedCount;
//     }
// }
