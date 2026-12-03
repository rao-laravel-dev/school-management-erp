<?php

namespace App\Http\Controllers\Backend;

use App\Exports\StudentsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreStudentDiscountRequest;
use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Models\AcademicYear;
use App\Models\BillingSetting;
use App\Models\DiscountPolicy;
use App\Models\Enrollment;
use App\Models\FeeStructure;
use App\Models\Group;
use App\Models\ParentProfile;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SiteSetting;
use App\Models\Student;
use App\Models\StudentDiscount;
use App\Models\FeeVoucher;
use App\Models\StudentFees;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BillingService;
use App\Services\DiscountService;
use App\Services\FeeVoucherService;
use App\Services\ImageService;
use Barryvdh\DomPDF\Facade\Pdf;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Maatwebsite\Excel\Facades\Excel;

class StudentController extends Controller
{
    /**
     * Variable inject type declaration to clear blue warning matrix.
     * @var ImageService
     */
    protected $imageService;

    /**
     * 1. Constructor: Unified ImageService Dependency Injection
     */
    public function __construct(ImageService $imageService)
    {
        $this->imageService = $imageService;
    }

    /**
     * 2. INDEX: Display Datatable / List of All Enrolled Students
     */
    public function AllStudent()
    {
        // 1. Dashboard Counters (Direct database se live aur sahi count)
        // old: $totalCount = User::whereHas('studentProfile')->count();
        // old: $activeCount = User::where('status', 1)->whereHas('studentProfile')->count();
        // old: $inactiveCount = User::whereIn('status', [0, 2])->whereHas('studentProfile')->count();
        $counts = $this->studentCounts();
        $totalCount = $counts['total'];
        $activeCount = $counts['active'];
        $inactiveCount = $counts['inactive']; // 0 aur Pending 2 (School Left alag card)
        $leftCount = $counts['left'];
        $passedOutCount = $counts['passed_out']; // T356

        // 2. Aapka purana Enrollment data fetch karne ka logic
        $sessionId = $this->getActiveSessionId();
        $enrollments = Enrollment::with([
            'student.user',
            'student.parent.user',
            'schoolClass',
            'section',
            'group'
        ])
            ->whereHas('student') // soft-deleted student wali enrollment skip (warna table_rows 500)
            ->whereHas('student', fn($q) => $q->where('status', Student::STATUS_ACTIVE)) // T356: default Status filter = Active (old: all statuses)
            ->when($sessionId, fn($q) => $q->where(fn($w) => AcademicYear::whereCurrentOrGap($w))) // promote ke baad purane saal ki row dobara na aaye (gap class ke Active students bhi)
            ->latest()
            ->get();

        // 3. Dropdowns ke liye Classes aur Groups
        $classes = SchoolClass::where('status', 1)->get();
        $groups = Group::where('status', 1)->get();

        // 4. Variables ko view mein bhej diya
        return view('admin.students.index_student', compact(
            'enrollments',
            'classes',
            'groups',
            'totalCount',
            'activeCount',
            'inactiveCount',
            'leftCount',
            'passedOutCount'
        ));
    }
// End Method

    // Student cards ke counts: page load, StudentStatus aur ApproveAdmission teeno yahi use karte hain (users.status par, School Left students.status 4)
    private function studentCounts(): array
    {
        $notLeft = fn($q) => $q->where('status', '!=', Student::STATUS_LEFT);

        return [
            'total' => User::whereHas('studentProfile')->count(),
            'active' => User::where('status', 1)->whereHas('studentProfile', $notLeft)->count(),
            // old: 'inactive' => User::whereIn('status', [0, 2])->... (Pending 2 bhi Inactive mein gin raha tha)
            'inactive' => User::where('status', 0)->whereHas('studentProfile', $notLeft)->count(),
            'pending' => User::where('status', 2)->whereHas('studentProfile', $notLeft)->count(),
            'left' => User::whereHas('studentProfile', fn($q) => $q->where('status', Student::STATUS_LEFT))->count(),
            // T356: Passed Out is not a students.status; it is the latest enrollment's enroll_status 5 (School Left students excluded)
            'passed_out' => Enrollment::latestPassedOut()->whereHas('student', fn($q) => $q->where('status', '!=', Student::STATUS_LEFT))->count(),
        ];
    }

    // Status filter (active / inactive / pending / left) students.status par; khali ya galat value = sab
    private function applyStatusFilter($query, $status)
    {
        // T356: passed_out = latest enrollment is Passed Out (callers drop the current-session scope for it)
        if ($status === 'passed_out') {
            $query->latestPassedOut()->whereHas('student', fn($q) => $q->where('status', '!=', Student::STATUS_LEFT));
            return $query;
        }

        if ($status !== null && isset(Student::STATUS_FILTERS[$status])) {
            $query->whereHas('student', fn($q) => $q->where('status', Student::STATUS_FILTERS[$status]));
        }

        return $query;
    }

    /**
     * 3. CREATE VIEW: Render Form Payload Components
     */
    public function AddStudent(Request $request)
    {
        $classes = SchoolClass::where('status', 1)
            ->orderBy('numeric_name', 'ASC')
            ->get();

        $selected_class = $request->get('class_id') ?? old('class_id');
        $sections = collect();

        if ($selected_class) {
            $sections = Section::whereHas('schoolClasses', function ($q) use ($selected_class) {
                $q->where('school_class_id', $selected_class)
                    ->where('school_class_section.status', 1);
            })
                ->where('status', 1)
                ->orderBy('name', 'ASC')
                ->get();

            // server-rendered section options ko bhi data-group chahiye (validation error ke baad lock dobara lagne ke liye)
            $sectionGroups = DB::table('school_class_section')->where('school_class_id', $selected_class)->pluck('group_id', 'section_id');
            $sections->each(fn($s) => $s->setAttribute('group_id', $sectionGroups[$s->id] ?? null));
        }

        $groups = Group::where('status', 1)->orderBy('name', 'ASC')->get();
        $classGroups = $this->classGroupMap(); // T372: class_id => [group ids] (Group dropdown sirf grouped class par)

        // 👇 fix: 'category' column ab exist nahi karta, 'policy_type' se order karo
        $discountPolicies = DiscountPolicy::with('category')->selectable()->where('status', 1)->orderBy('policy_type')->get(); // Custom Concession is set from Collect Fees only

        // 👇 naya — category & house dropdowns ke liye
        $categories = \App\Models\StudentCategory::where('status', 1)->orderBy('name')->get();
        $houses = \App\Models\StudentHouse::where('status', 1)->orderBy('name')->get();

        // Sibling vs scholarship check ke liye (Billing Settings mein chuni hui category)
        $scholarshipCategoryId = (new DiscountService())->scholarshipCategoryId();

        return view('admin.students.create_student', compact(
            'classes',
            'sections',
            'groups',
            'classGroups',
            'selected_class',
            'discountPolicies',
            'categories',   // 👈 naya
            'houses',       // 👈 naya
            'scholarshipCategoryId'
        ));
    }
// End Method

    // T372: class_id => [group ids] (class_subject se), create/edit form ka Group dropdown isi se show/hide hota hai
    private function classGroupMap(): array
    {
        return SchoolClass::groupedClassMap(); // sirf 2+ groups wali classes (single-group class = no Group field)
    }

    // T372: class mein groups nahi = group null; groups hain aur form se khali = section ka default group
    private function resolveStudentGroup($classId, $sectionId, $groupId)
    {
        $classGroupIds = SchoolClass::classGroupIds($classId);
        if (empty($classGroupIds)) {
            return null;
        }
        // T372: section ka default group ho to wohi (form lock + tampering se bachao, posted group ignore)
        $defaultGroupId = SchoolClass::sectionDefaultGroupId($classId, $sectionId);
        if ($defaultGroupId) {
            return $defaultGroupId;
        }
        if (empty($groupId)) {
            return null;
        }

        return $groupId;
    }

    /**
     * 4. DEPENDENCY FETCH: Dynamic Section Population Matrix (AJAX)
     */
    public function getSectionsByClass($class_id)
    {
        if (!$class_id) {
            return response()->json([
                'status' => 'error',
                'data' => []
            ], 400);
        }

        try {
            $sections = Section::whereHas('schoolClasses', function ($q) use ($class_id) {
                $q->where('school_class_id', $class_id)
                    ->where('school_class_section.status', 1);
            })
                ->where('status', 1)
                ->orderBy('name', 'ASC')
                ->get(['id', 'name']);

            // T372: section ka default group (school_class_section.group_id), form isi se Group auto-fill karta hai
            $sectionGroups = DB::table('school_class_section')->where('school_class_id', $class_id)->pluck('group_id', 'section_id');
            $sections->each(fn($s) => $s->setAttribute('group_id', $sectionGroups[$s->id] ?? null));

            return response()->json([
                'status' => 'success',
                'data' => $sections
            ], 200);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function getGroupsByClass($class_id)
    {
        // Enrollments table se unique group_ids uthayein jo is class_id se related hain
        $groups = Enrollment::where('class_id', $class_id)
            ->with('group') // Enrollment model mein 'group' relation hona chahiye
            ->whereHas('group') // Sirf wahi enrollments jinka group exist karta hai
            ->get()
            ->pluck('group') // Sirf group ka data lein
            ->unique('id')   // Duplicate hatayein
            ->values();      // Index reset karein

        return response()->json([
            'status' => 'success',
            'data' => $groups
        ]);
    }


    public function FilterStudents(Request $request)
    {
        // 1. Student model se start karne ke bajaye Enrollment se start karein
        // Kyunke enrollments table mein sab kuch linked hai.
        $sessionId = $this->getActiveSessionId();
        $query = Enrollment::with(['student.user', 'schoolClass', 'section', 'group'])
            ->whereHas('student') // soft-deleted student wali enrollment skip
            // old: ->when($sessionId, ...) ; T356: Passed Out filter looks at the latest enrollment of any session
            ->when($sessionId && $request->input('status') !== 'passed_out', fn($q) => $q->where(fn($w) => AcademicYear::whereCurrentOrGap($w))); // sirf current session ki enrollment (+ gap class ke Active students)

        // 2. Dynamic Filtering (Condition checks)
        if ($request->filled('class_id')) {
            $query->where('class_id', $request->class_id);
        }
        if ($request->filled('section_id')) {
            $query->where('section_id', $request->section_id);
        }
        if ($request->filled('group_id')) {
            $query->where('group_id', $request->group_id);
        }
        $this->applyStatusFilter($query, $request->input('status'));

        // 👈 NAYA: Keyword search (Student ke first_name, last_name, admission_no par)
        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            // old (name / admission no only):
            // $query->whereHas('student', function ($q) use ($keyword) {
            //     $q->where('first_name', 'like', "%{$keyword}%")
            //         ->orWhere('last_name', 'like', "%{$keyword}%")
            //         ->orWhere('admission_no', 'like', "%{$keyword}%");
            // });
            // T358 R0: also match roll_no of this (current session) enrollment
            // $query->where(function ($k) use ($keyword) {
            //     $k->whereHas('student', function ($q) use ($keyword) {
            //         $q->where('first_name', 'like', "%{$keyword}%")
            //             ->orWhere('last_name', 'like', "%{$keyword}%")
            //             ->orWhere('admission_no', 'like', "%{$keyword}%");
            //     })->orWhere('roll_no', 'like', "%{$keyword}%");
            // });
            // T381: same word-by-word search as the table search box (shared with the export)
            $query->studentListSearch($keyword);
        }

        // 3. Execution
        $enrollments = $query->latest()->get();

        // 4. View Rendering
        // Note: Aapka partial view ab 'enrollments' object expect karega
        $html = view('admin.students.partials.table_rows', ['enrollments' => $enrollments])->render();

        return response()->json([
            'status' => 'success',
            'html' => $html,
            'count' => $enrollments->count()
        ]);
    }
    // End Method

    /**
     * 5. EXPORT (Excel): honors current class/section/group/keyword filters
     */
    public function ExportExcel(Request $request)
    {
        $siteSetting = SiteSetting::current();
        $logoPath = null;

        if ($siteSetting->logo) {
            $webpPath = public_path('uploads/site_setting/' . $siteSetting->logo);

            if (file_exists($webpPath)) {
                $tempPngPath = storage_path('app/public/temp_excel_logo.png');
                $manager = new ImageManager(new Driver());
                $manager->read($webpPath)->toPng()->save($tempPngPath);
                $logoPath = $tempPngPath;
            }
        }

        return Excel::download(
            new StudentsExport(
                $request->class_id,
                $request->section_id,
                $request->group_id,
                $request->keyword,
                $siteSetting,
                $logoPath,
                $request->input('status')
            ),
            'students_' . now()->format('Y-m-d_His') . '.xlsx'
        );
    }

    /**
     * 6. EXPORT (PDF): same filters, rendered via dompdf, with school logo/name
     */
    public function ExportPdf(Request $request)
    {
        // T381 / T358: old own query (10 columns, own keyword filter) replaced by StudentsExport (same filters, search and columns as Excel)
        //         $sessionId = $this->getActiveSessionId();
        //         $query = Enrollment::with(['student.user', 'student.parent', 'schoolClass', 'section', 'group'])
        //             ->whereHas('student') // soft-deleted student wali enrollment skip
        //             // old: ->when($sessionId, ...) ; T356: Passed Out filter looks at the latest enrollment of any session
        //             ->when($sessionId && $request->input('status') !== 'passed_out', fn($q) => $q->where(fn($w) => AcademicYear::whereCurrentOrGap($w))); // sirf current session ki enrollment (+ gap class ke Active students)
        // 
        //         if ($request->filled('class_id')) {
        //             $query->where('class_id', $request->class_id);
        //         }
        //         if ($request->filled('section_id')) {
        //             $query->where('section_id', $request->section_id);
        //         }
        //         if ($request->filled('group_id')) {
        //             $query->where('group_id', $request->group_id);
        //         }
        //         $this->applyStatusFilter($query, $request->input('status'));
        //         if ($request->filled('keyword')) {
        //             $keyword = $request->keyword;
        //             // old (name / admission no only):
        //             // $query->whereHas('student', function ($q) use ($keyword) {
        //             //     $q->where('first_name', 'like', "%{$keyword}%")
        //             //         ->orWhere('last_name', 'like', "%{$keyword}%")
        //             //         ->orWhere('admission_no', 'like', "%{$keyword}%");
        //             // });
        //             // T358 R0: same as the list filter, also match roll_no
        //             $query->where(function ($k) use ($keyword) {
        //                 $k->whereHas('student', function ($q) use ($keyword) {
        //                     $q->where('first_name', 'like', "%{$keyword}%")
        //                         ->orWhere('last_name', 'like', "%{$keyword}%")
        //                         ->orWhere('admission_no', 'like', "%{$keyword}%");
        //                 })->orWhere('roll_no', 'like', "%{$keyword}%");
        //             });
        //         }
        // 
        //         $enrollments = $query->latest()->get();

        $classLabel = $request->filled('class_id')
            ? optional(SchoolClass::find($request->class_id))->name
            : 'All Classes';

        // Site Setting se school name + logo (agar exist karta hai)
        $siteSetting = SiteSetting::current();
        $logoPath = null;

        if ($siteSetting->logo) {
            $webpPath = public_path('uploads/site_setting/' . $siteSetting->logo);

            if (file_exists($webpPath)) {
                // dompdf WebP reliably render nahi karta — temp PNG banate hain
                $tempPngPath = storage_path('app/public/temp_pdf_logo.png');
                $manager = new ImageManager(new Driver());
                $manager->read($webpPath)->toPng()->save($tempPngPath);
                $logoPath = $tempPngPath;
            }
        }

        // T381 / T358: rows + headings come from StudentsExport, so PDF = Excel (same filters, table search, columns, order)
        $export   = new StudentsExport($request->class_id, $request->section_id, $request->group_id, $request->keyword, $siteSetting, null, $request->input('status'));
        $headings = $export->headings();
        $rows     = $export->collection()->map(fn($e) => $export->map($e))->values();

        // old: Pdf::loadView('admin.students.pdf', compact('enrollments', 'classLabel', 'siteSetting', 'logoPath'))->setPaper('a4', 'landscape');
        $pdf = Pdf::loadView('admin.students.pdf', compact('headings', 'rows', 'classLabel', 'siteSetting', 'logoPath'))
            ->setPaper('a3', 'landscape');

        return $pdf->download('students_' . now()->format('Y-m-d_His') . '.pdf');
    }
// End Method

    /**
     * 5. SMART LOGIC: Live AJAX Generation Layer for Unique Identifiers
     */
    public function GetNextAcademicIdentifiers(Request $request)
    {
        $classId   = $request->class_id;
        $sectionId = $request->section_id;
        $groupId   = $request->group_id;

        if (!$classId || !$sectionId) {
            return response()->json(['success' => false, 'message' => 'Required parameters missing.']);
        }

        $activeYear = AcademicYear::where('is_current', 1)->first();
        if (!$activeYear) {
            return response()->json(['success' => false, 'message' => 'No active academic year configured.']);
        }

        $classModel = SchoolClass::find($classId);
        if (!$classModel) {
            return response()->json(['success' => false, 'message' => 'Class configuration not found.']);
        }

        $sectionModel = Section::find($sectionId);
        $groupModel   = Group::find($groupId);
        $sessionName  = trim($activeYear->name);

        // --- Admission No preview ---
        [$prefix, $yearPart, $admMaxSeq] = $this->buildAdmissionSequence($sessionName);
        $admission_no = $prefix . '-' . $yearPart . '-' . str_pad($admMaxSeq + 1, 4, '0', STR_PAD_LEFT);

        // --- Roll No preview ---
        // old roll format (class-section-seq), kept for reference:
        // [$classCode, $sectionChar, $groupCode, $rollMaxSeq] = $this->buildRollSequence($classModel, $sectionModel, $groupModel, $activeYear->id);
        // $seqStr = str_pad($rollMaxSeq + 1, 2, '0', STR_PAD_LEFT);
        // $roll_no = $groupCode
        //     ? "{$classCode}-{$groupCode}-{$sectionChar}-{$seqStr}"
        //     : "{$classCode}-{$sectionChar}-{$seqStr}";
        // $roll_no = Enrollment::nextRollNo($activeYear); // T358 R0 first version (YY + 4-digit serial), replaced
        // T358 R0 (rev 2): YY + class code + section digit + 2-digit serial (clear error message goes to the form)
        try {
            $roll_no = null;
            if ($request->filled('student_id')) {
                // edit form: same class + section as the student's current roll = keep that roll (group change alone does not change it)
                $curRoll = Enrollment::where('student_id', $request->student_id)->where('academic_year_id', $activeYear->id)->value('roll_no');
                if ($curRoll && Enrollment::hasRollPrefix($curRoll, Enrollment::rollPrefix($activeYear, $classModel, $sectionModel))) {
                    $roll_no = $curRoll;
                }
            }
            if (!$roll_no) {
                $roll_no = Enrollment::nextRollNo($activeYear, $classModel, $sectionModel);
            }
        } catch (Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }

        return response()->json([
            'success'      => true,
            'admission_no' => $admission_no,
            'roll_no'      => $roll_no,
        ]);
    }

    /**
     * =====================================================================
     * 1. STORE METHOD (final version — already working, included for reference)
     * =====================================================================
     */
    public function StoreStudent(StoreStudentRequest $request)
    {
        DB::beginTransaction();

        try {
            $activeYear = AcademicYear::where('is_current', 1)->first();
            if (!$activeYear) {
                throw new Exception("Active Academic Year setting configuration table entry is missing.");
            }
            $academic_year_id = $activeYear->id;

            $classId   = $request->class_id;
            $sectionId = $request->section_id;
            $groupId   = $this->resolveStudentGroup($classId, $sectionId, $request->group_id); // T372
            $sessionName = trim($activeYear->name);

            $classModel = SchoolClass::find($classId);
            if (!$classModel) {
                return response()->json(['success' => false, 'message' => 'Class configuration not found.']);
            }
            $sectionModel = Section::find($sectionId);
            $groupModel   = Group::find($groupId);

            // 👇 NAYA — Existing Student mode check (Adm No manual vs auto-generated)
            $isExistingStudent = $request->boolean('is_existing_student');

            if ($isExistingStudent) {
                // Existing student: Admission No form se manually diya gaya hai (permanent, purane school record se)
                $admission_no = trim($request->admission_no);

                // Race-condition safety re-check (FormRequest unique rule already validate kar chuka hai)
                if (User::where('username', $admission_no)->exists() || Student::where('admission_no', $admission_no)->exists()) {
                    throw new Exception("This Admission No ('{$admission_no}') is already allocated to another student entity.");
                }
            } else {
                // --- Admission No base (naya student — auto-generate) ---
                [$prefix, $yearPart, $admMaxSeq] = $this->buildAdmissionSequence($sessionName);
                $admissionIncrement = $admMaxSeq + 1;
                $admission_no = null; // retry-loop ke andar generate hoga
            }

            // --- Roll No base (hamesha auto-generate, existing student ke liye bhi) ---
            // old roll format (class-section-seq), kept for reference:
            // [$classCode, $sectionChar, $groupCode, $rollMaxSeq] = $this->buildRollSequence($classModel, $sectionModel, $groupModel, $academic_year_id);
            // $rollIncrement = $rollMaxSeq + 1;

            // RETRY-GUARD — clash hone par khud agla number try karta hai
            $maxAttempts = 50;
            $attempt = 0;
            // $customNumericRollNo = Enrollment::nextRollNo($activeYear); // T358 R0 first version, replaced
            $customNumericRollNo = Enrollment::nextRollNo($activeYear, $classModel, $sectionModel); // T358 R0 (rev 2): YY + class code + section digit + serial

            do {
                if (!$isExistingStudent) {
                    $admission_no = $prefix . '-' . $yearPart . '-' . str_pad($admissionIncrement, 4, '0', STR_PAD_LEFT);
                }

                // old roll format lines (class-section-seq), kept for reference:
                // $seqStr = str_pad($rollIncrement, 2, '0', STR_PAD_LEFT);
                // $customNumericRollNo = $groupCode
                //     ? "{$classCode}-{$groupCode}-{$sectionChar}-{$seqStr}"
                //     : "{$classCode}-{$sectionChar}-{$seqStr}";

                $usernameTaken  = User::where('username', $admission_no)->exists();   // 👈 admission_no check
                $admissionTaken = Student::where('admission_no', $admission_no)->exists();
                // T358 R0: roll no is school-wide unique per session (any class, withTrashed)
                $rollTaken      = Enrollment::withTrashed()->where('roll_no', $customNumericRollNo)
                    ->where('academic_year_id', $academic_year_id)
                    ->exists();

                if ($isExistingStudent) {
                    // 👇 NAYA — Admission No fixed hai (manual), sirf Roll No ka clash resolve karna hai
                    if (!$rollTaken) {
                        break;
                    }
                    $customNumericRollNo = Enrollment::nextRollNo($activeYear, $classModel, $sectionModel, (int) substr($customNumericRollNo, 5));
                } else {
                    if (!$usernameTaken && !$admissionTaken && !$rollTaken) {
                        break;
                    }

                    if ($usernameTaken || $admissionTaken) $admissionIncrement++;   // 👈 dono checks se increment
                    if ($rollTaken) $customNumericRollNo = Enrollment::nextRollNo($activeYear, $classModel, $sectionModel, (int) substr($customNumericRollNo, 5));
                }

                $attempt++;
            } while ($attempt < $maxAttempts);

            if ($attempt >= $maxAttempts) {
                throw new Exception("Roll No / Admission No generate nahi ho saka — {$maxAttempts} attempts ke baad bhi free number nahi mila.");
            }

            // SIBLING PROFILE CHECK MATRIX
            $fatherCnicClean = trim($request->father_cnic);
            $parentProfile = ParentProfile::where('father_cnic', $fatherCnicClean)->first();

            if (!$parentProfile) {
                if (User::where('username', $fatherCnicClean)->exists()) {
                    throw new Exception("This Father CNIC unique identifier is already allocated to another system user entity.");
                }

                // Guardian email optional
                $guardianEmail = $request->filled('guardian_email') ? strtolower(trim($request->guardian_email)) : null;

                $parentUser = User::create([
                    'name'     => $request->father_name,
                    'username' => $fatherCnicClean,
                    'email'    => $guardianEmail,
                    'password' => Hash::make($request->guardian_password), // guardian password (father/mother se independent)
                    'role_id'  => 7,
                    'status'   => 2,
                ]);

                $parentUser->assignRole('parent');

                $fatherPhoto = $request->hasFile('father_photo') ? $this->imageService->upload($request->file('father_photo'), 'uploads/parents') : null;
                $motherPhoto = $request->hasFile('mother_photo') ? $this->imageService->upload($request->file('mother_photo'), 'uploads/parents') : null;

                if ($request->input('is_guardian') === 'father') {
                    $guardianPhoto = $fatherPhoto;
                } elseif ($request->input('is_guardian') === 'mother') {
                    $guardianPhoto = $motherPhoto;
                } else {
                    $guardianPhoto = $request->hasFile('guardian_photo') ? $this->imageService->upload($request->file('guardian_photo'), 'uploads/parents') : null;
                }

                $fCnicFront = $request->hasFile('father_cnic_front') ? $this->imageService->upload($request->file('father_cnic_front'), 'uploads/documents') : null;
                $fCnicBack  = $request->hasFile('father_cnic_back')  ? $this->imageService->upload($request->file('father_cnic_back'), 'uploads/documents') : null;
                $mCnicFront = $request->hasFile('mother_cnic_front') ? $this->imageService->upload($request->file('mother_cnic_front'), 'uploads/documents') : null;
                $mCnicBack  = $request->hasFile('mother_cnic_back')  ? $this->imageService->upload($request->file('mother_cnic_back'), 'uploads/documents') : null;

                $parentProfile = ParentProfile::create([
                    'user_id'           => $parentUser->id,
                    'father_name'       => $request->father_name,
                    'father_phone'      => $request->father_phone,
                    'father_photo'      => $fatherPhoto,
                    'mother_name'       => $request->mother_name,
                    'mother_phone'      => $request->mother_phone,
                    'mother_photo'      => $motherPhoto,
                    'is_guardian'       => $request->is_guardian,
                    'guardian_name'     => $request->guardian_name,
                    'guardian_relation' => $request->guardian_relation,
                    'guardian_phone'    => $request->guardian_phone,
                    'guardian_email'    => $request->guardian_email,
                    'guardian_address'  => $request->guardian_address,
                    'guardian_photo'    => $guardianPhoto,
                    'father_cnic'       => $fatherCnicClean,
                    'father_cnic_front' => $fCnicFront,
                    'father_cnic_back'  => $fCnicBack,
                    'mother_cnic'       => $request->mother_cnic,
                    'mother_cnic_front' => $mCnicFront,
                    'mother_cnic_back'  => $mCnicBack,
                ]);
            }

            // CREATE STUDENT AUTH ACCOUNT
            $studentUser = User::create([
                'name'     => $request->first_name . ' ' . $request->last_name,
                'username' => $admission_no,
                'email'    => null,   // student ka email form me nahi hai — hamesha null
                'password' => Hash::make($request->password),
                'role_id'  => 8,
                'status'   => 2,
            ]);

            $studentUser->assignRole('student');

            $studentPhoto = $request->hasFile('student_photo') ? $this->imageService->upload($request->file('student_photo'), 'uploads/students') : null;

            $student = Student::create([
                'user_id'          => $studentUser->id,
                'parent_id'        => $parentProfile->id,
                'admission_no'     => $admission_no,
                'roll_number'      => $customNumericRollNo,
                'first_name'       => $request->first_name,
                'last_name'        => $request->last_name,
                'gender'           => $request->gender,
                'date_of_birth'    => $request->date_of_birth,
                'admission_date'   => $request->admission_date,
                'category_id'      => $request->category_id,
                'house_id'         => $request->house_id,
                'religion'         => $request->religion,
                'caste'            => $request->caste,
                'blood_group'      => $request->blood_group,
                'height'           => $request->height,
                'weight'           => $request->weight,
                'measurement_date' => $request->measurement_date,
                'photo'            => $studentPhoto,
                'medical_history'  => $request->medical_history,
            ]);

            Enrollment::create([
                'student_id'       => $student->id,
                'academic_year_id' => $academic_year_id,
                'class_id'         => $classId,
                'section_id'       => $sectionId,
                'group_id'         => $groupId,
                'roll_no'          => $customNumericRollNo,
                'enroll_status'    => 1,
            ]);

            $selectedPolicyIds = $request->input('discount_policy_ids', []);

            foreach ($selectedPolicyIds as $policyId) {
                StudentDiscount::create([
                    'student_id'         => $student->id,
                    'discount_policy_id' => $policyId,
                    'remarks'            => $request->input('discount_remarks'),
                    'approved_by'        => auth()->id(),
                    'status'             => 1,
                ]);
            }

            // old: $discountService = new DiscountService(); (fee rows ab BillingService::createFeeRow() se, discount discountFor() SUM)
            $billing = app(BillingService::class);

            $feeStructures = FeeStructure::with('feeType')
                ->where('school_class_id', $classId)
                ->where('academic_year_id', $academic_year_id)
                ->get();

            $admissionGroupId = null; // 👈 admission ki saari one-time fees isi group_id se linked hongi (single receipt)

            // One-time rows due date: this month's due day from Billing Settings (fallback 10, capped to days in month), same as BillingService monthly rows
            $admissionBilling   = BillingSetting::where('academic_year_id', $academic_year_id)->first();
            $admissionMonth     = \Carbon\Carbon::parse($request->admission_date ?: now())->startOfMonth();
            $admissionDueDate   = $admissionMonth->copy()->day(min((int) ($admissionBilling ? $admissionBilling->fee_due_day : 0) ?: 10, $admissionMonth->daysInMonth))->toDateString();

            // T400: "Collect admission fee now" (default ON = paid + receipt); OFF = unpaid row, collected later via Collect Fees / voucher
            $collectNow = $request->boolean('collect_admission_fee', true);

            foreach ($feeStructures as $fs) {
                $frequency = $fs->feeType->frequency ?? 'monthly';

                if ($frequency === 'one_time') {
                    // Abhi bani StudentDiscount rows (selected policies) is student ki active discounts hain
                    $studentDiscounts = $billing->activeDiscounts(collect([$student->id]), $fs)->get($student->id);
                    $discountAmt      = $billing->discountFor($studentDiscounts, $fs);

                    $payableAmt = max(0, (float) $fs->amount - $discountAmt);

                    $studentFee = $billing->createFeeRow([
                        'fee_structure_id' => $fs->id,
                        'student_id'       => $student->id,
                        'fee_type_id'      => $fs->fee_type_id,
                        'amount'           => $fs->amount,
                        // 'paid_amount'   => $payableAmt, // old: always paid at admission; now only when $collectNow (see below)
                        // 'due_date'      => $fs->due_date, // old: structure date (e.g. 10 Aug); now this month's Billing Settings due day, like the monthly rows
                        // 'due_date'      => $admissionDueDate, // old: before T400; unpaid row gets firstDueDate() (due day passed = today + validity days)
                        'due_date'         => $collectNow ? $admissionDueDate : $this->firstDueDate($admissionDueDate, $admissionBilling),
                        'period'           => \Carbon\Carbon::parse($request->admission_date ?: now())->format('Y-m'), // admission month: unique index protects this row too
                        // 'status'        => 'paid', // old: 👈 admission ke waqt hi paid mark; now only when $collectNow (below)
                    ] + ($collectNow ? ['paid_amount' => $payableAmt, 'status' => 'paid'] : []), $studentDiscounts, $fs);

                    // 👇 sirf tab Transaction banayein jab kuch actually payable ho (0 discount-se-clear fee ke liye transaction nahi chahiye)
                    // old: if ($payableAmt > 0) {
                    if ($collectNow && $payableAmt > 0) {
                        $transaction = Transaction::create([
                            'payment_group_id' => $admissionGroupId,
                            'bank_account_id'  => null,
                            'user_id'          => auth()->id(),
                            'student_fee_id'   => $studentFee->id,
                            'type'             => 'income',
                            'category'         => 'fee',
                            'amount'           => $payableAmt,
                            'payment_method'   => 'cash',
                            'reference_no'     => null,
                            'transaction_date' => $request->admission_date ?? now(),
                            'note'             => 'Collected at admission',
                        ]);

                        if ($admissionGroupId === null) {
                            $admissionGroupId = $transaction->id;
                            $transaction->payment_group_id = $admissionGroupId;
                            $transaction->save();
                        } else {
                            $transaction->payment_group_id = $admissionGroupId;
                            $transaction->save();
                        }
                    }
                }
            }

            DB::commit();

            return redirect()->route('students.index')
                // old: ->with('toastr-success', "Enrollment successful! Login ID: {$admission_no} | Roll No: {$customNumericRollNo}");
                ->with('toastr-success', "Enrollment successful! Login ID: {$admission_no} | Roll No: {$customNumericRollNo}" . ($collectNow ? '' : ' | Admission fee: unpaid'));
        } catch (Exception $e) {
            DB::rollback();
            return redirect()->back()
                ->withInput()
                ->with('toastr-error', 'Database Layer Crash Interception: ' . $e->getMessage());
        }
    }
    // End Method

    /**
     * T400: first due date of a NEW student's fee rows. This month's due date if it is still today or later;
     * if the due day already passed: today + Billing Settings voucher_validity_days (NULL/0 = today), so no late fee / overdue on day one.
     */
    private function firstDueDate(string $dueDate, ?BillingSetting $setting): string
    {
        if ($dueDate >= today()->toDateString()) {
            return $dueDate;
        }

        return today()->addDays((int) ($setting ? $setting->voucher_validity_days : 0))->toDateString();
    }

    /**
     * Dynamic Sibling Fetch & Auto-Population Data Interceptor
     */
    public function CheckParentProfile($cnic)
    {
        try {
            // Clean incoming CNIC string formatting
            $cleanCnic = trim($cnic);

            // Find if parent exists
            $parent = ParentProfile::where('father_cnic', $cleanCnic)->first();

            if (!$parent) {
                return response()->json([
                    'success' => false,
                    'message' => 'New parent configuration layout initialized.'
                ], 200);
            }

            // Count how many children this parent currently has active in system
            $childrenCount = Student::where('parent_id', $parent->id)->count();

            // Naya bacha is parent ka (childrenCount + 1)wan bacha hoga: uski real sibling policies
            $childNumber     = $childrenCount + 1;
            $siblingPolicies = DiscountPolicy::with('feeType')
                ->where('policy_type', 'sibling')
                ->where('trigger_value', $childNumber)
                ->where('status', 1)
                ->get()
                ->map(fn($p) => [
                    'name'      => $p->name,
                    'fee_type'  => optional($p->feeType)->name ?: 'All Fees',
                    'value'     => $this->discountValueLabel($p),
                ])
                ->values();

            return response()->json([
                'success' => true,
                'sibling_detected' => true,
                'children_count' => $childrenCount,
                'child_number' => $childNumber,
                'sibling_policies' => $siblingPolicies,
                'parent_data' => [
                    'father_name'       => $parent->father_name,
                    'father_phone'      => $parent->father_phone,
                    'mother_name'       => $parent->mother_name,
                    'mother_phone'      => $parent->mother_phone,
                    'is_guardian'       => $parent->is_guardian,
                    'guardian_name'     => $parent->guardian_name,
                    'guardian_relation' => $parent->guardian_relation,
                    'guardian_email'    => $parent->guardian_email,    // 🔥 Field Added
                    'guardian_phone'    => $parent->guardian_phone,
                    'guardian_address'  => $parent->guardian_address,  // 🔥 Field Added
                    'mother_cnic'       => $parent->mother_cnic,       // 🔥 Field Added
                ]
            ], 200);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error processing request: ' . $e->getMessage()
            ], 500);
        }
    }
    // End Method


    public function getFeeStructure(Request $request)
    {
        $classId   = $request->class_id;
        $policyIds = $request->input('discount_policy_ids', []); // 👈 ab array

        if (!$classId) {
            return response()->json(['success' => false, 'message' => 'Class ID required.']);
        }

        $activeYear = AcademicYear::where('is_current', 1)->first();
        if (!$activeYear) {
            $html = '<div class="alert alert-warning mb-0 small border-0">Active academic year set nahi hai.</div>';
            return response()->json(['success' => true, 'html' => $html, 'total' => 0]);
        }

        $feeStructures = FeeStructure::with('feeType')
            ->where('school_class_id', $classId)
            ->where('academic_year_id', $activeYear->id)
            ->orderBy('id')
            ->get();

        if ($feeStructures->isEmpty()) {
            $html = '<div class="alert alert-warning mb-0 small border-0">
            <i class="bx bx-error-circle me-1"></i> Is class ke liye abhi tak koi fee structure configure nahi hui.
          </div>';
            return response()->json(['success' => true, 'html' => $html, 'total' => 0]);
        }

        $discountService = new DiscountService();
        $oneTimeTotal = 0;
        $rows = '';

        foreach ($feeStructures as $fs) {
            $frequency = $fs->feeType->frequency ?? 'monthly';
            $frequencyLabel = ucfirst(str_replace('_', '-', $frequency));

            $discountAmt = $discountService->calculateDiscount(
                (float) $fs->amount,
                $fs->fee_type_id,
                $policyIds
            );
            $payable = $fs->amount - $discountAmt;

            if ($frequency === 'one_time') {
                $oneTimeTotal += $payable;
            }

            $badgeClass = match ($frequency) {
                'one_time' => 'bg-success',
                'monthly'  => 'bg-info',
                'annual'   => 'bg-warning text-dark',
                default    => 'bg-secondary',
            };

            $discountCell = $discountAmt > 0
                ? '<span class="text-danger">-' . number_format($discountAmt, 2) . '</span>'
                : '0.00';

            $rows .= '<tr>
                        <td><span class="fw-bold text-dark">' . e($fs->feeType->name ?? 'N/A') . '</span></td>
                        <td><span class="badge ' . $badgeClass . '">' . e($frequencyLabel) . '</span></td>
                        <td>' . ($fs->due_date ? e($fs->due_date->format('d M Y')) : '--') . '</td>
                        <td class="text-end">' . number_format($fs->amount, 2) . '</td>
                        <td class="text-end">' . $discountCell . '</td>
                        <td class="text-end fw-bold">' . number_format($payable, 2) . '</td>
                    </tr>';
        }

        $html = '
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Fee Head</th>
                                <th>Type</th>
                                <th>Due Date</th>
                                <th class="text-end">Amount (PKR)</th>
                                <th class="text-end">Discount</th>
                                <th class="text-end">Payable</th>
                            </tr>
                        </thead>
                        <tbody>' . $rows . '</tbody>
                        <tfoot>
                            <tr class="table-light">
                                <th colspan="5" class="text-end">Payable at Admission (One-Time)</th>
                                <th class="text-end">' . number_format($oneTimeTotal, 2) . '</th>
                            </tr>
                        </tfoot>
                    </table>
                    <div class="alert alert-info mt-2 mb-0 small border-0">
                        <i class="bx bx-info-circle me-1"></i> Recurring fees (Monthly/Quarterly) alag se collect hongi enrollment ke baad.
                    </div>
                </div>';

        return response()->json(['success' => true, 'html' => $html, 'total' => $oneTimeTotal]);
    }
    // End Method

    public function getStudentDetails($id)
    {
        // Student ko Enrollment ke through fetch karein
        $enrollment = Enrollment::with(['student.user', 'student.parent', 'schoolClass', 'section', 'attendance'])
            ->where('student_id', $id)
            ->latest()
            ->firstOrFail();

        $student = $enrollment->student;

        // Monthly Fee: class ka current monthly structure - discountFor() (SUM, Custom Concession included). Collection concession is NOT part of it
        $billing    = app(BillingService::class);
        $monthlyFee = ['items' => [], 'amount' => 0, 'discount' => 0, 'net' => 0];
        $structures = FeeStructure::with('feeType')
            ->where('school_class_id', $enrollment->class_id)
            ->where('academic_year_id', $enrollment->academic_year_id)
            ->get()
            ->filter(fn($fs) => $fs->feeType && $fs->feeType->frequency === 'monthly' && !$fs->feeType->is_per_student);

        foreach ($structures as $fs) {
            $discounts = $billing->activeDiscounts([$student->id], $fs)->get($student->id);
            $discount  = $billing->discountFor($discounts, $fs);
            $monthlyFee['items'][]  = ['name' => $fs->feeType->name, 'amount' => (float) $fs->amount, 'discount' => (float) $discount, 'net' => (float) $fs->amount - (float) $discount];
            $monthlyFee['amount']  += (float) $fs->amount;
            $monthlyFee['discount'] += (float) $discount;
            $monthlyFee['net']     += (float) $fs->amount - (float) $discount;
        }

        // Current Month Fee (this month's rows + voucher): only with fee collection access
        $currentFees       = null;
        $currentVoucher    = null;
        $currentMonthLabel = now()->format('F Y');
        if (auth()->user()->can('access-fee-collections')) {
            $month      = now()->format('Y-m');
            $monthStart = now()->startOfMonth()->toDateString();
            $monthEnd   = now()->endOfMonth()->toDateString();

            $currentFees = StudentFees::with(['feeType', 'feeAssignment'])
                ->withSum('transactions as concession_sum', 'discount')
                ->where('student_id', $student->id)
                ->where('status', '!=', 'excluded')
                ->where(function ($q) use ($month, $monthStart, $monthEnd) {
                    $q->where('period', $month)
                        ->orWhere(function ($q2) use ($monthStart, $monthEnd) {
                            $q2->whereNull('period')->whereBetween('due_date', [$monthStart, $monthEnd]);
                        });
                })
                ->orderBy('id')
                ->get();

            $currentVoucher = FeeVoucher::where('student_id', $student->id)->where('period', $month)->first();
        }

        // Student Ledger: same statement() as the Student Ledger page, current academic year
        $ledger = null;
        if (auth()->user()->can('access-student-ledger')) {
            $ledger = app(FeeVoucherService::class)->statement($student->id, AcademicYear::where('is_current', 1)->value('id'));
        }

        // old: compact('student', 'enrollment')
        return view('admin.students.details_partial', compact('student', 'enrollment', 'monthlyFee', 'currentFees', 'currentVoucher', 'currentMonthLabel', 'ledger'))->render();
    }

    // --- 🅰️ EDIT METHOD ---
    public function EditStudent($id)
    {
        // 1. Student aur uski current enrollment history nikaalein
        $student = Student::with(['user', 'parent', 'currentEnrollment'])->findOrFail($id);

        // Pehle check karein ke enrollment mapping database me majood hai ya nahi
        // Agar enrollment table me class_id hai, to wo uthao, warna safe side fallback do
        $classId = $student->currentEnrollment->class_id ?? null;

        $classes = SchoolClass::all();
        $groups = Group::all();
        $academic_years = AcademicYear::all();

        // category & house dropdowns DB se (create page jaisa)
        $categories = \App\Models\StudentCategory::where('status', 1)->orderBy('name')->get();
        $houses = \App\Models\StudentHouse::where('status', 1)->orderBy('name')->get();

        // 2. Mapping Pivot Table se dynamic active sections nikaalein
        $sections = collect(); // Fallback empty collection
        if ($classId) {
            $sections = DB::table('sections')
                ->join('school_class_section', 'sections.id', '=', 'school_class_section.section_id')
                ->where('school_class_section.school_class_id', $classId)
                ->select('sections.id', 'sections.name', 'school_class_section.group_id') // T372: group_id = section ka default group
                ->get();
        }
        $classGroups = $this->classGroupMap(); // T372

        // Read-only fee cards on edit (existing discounts + allocated fees); update does not touch them
        $discounts = StudentDiscount::with('discountPolicy.feeType')->where('student_id', $student->id)->get();
        $studentFees = StudentFees::with('feeType')->withSum('transactions as concession_sum', 'discount')->where('student_id', $student->id)->orderBy('due_date')->get();

        // Editable discount card: add dropdown + sibling/scholarship check
        $discountPolicies = DiscountPolicy::with(['feeType', 'category'])->selectable()->where('status', 1)->orderBy('policy_type')->orderBy('name')->get(); // Custom Concession is set from Collect Fees only
        $scholarshipCategoryId = (new DiscountService())->scholarshipCategoryId();

        return view('admin.students.edit_student', compact(
            'student',
            'classes',
            'sections',
            'groups',
            'classGroups',
            'academic_years',
            'categories',
            'houses',
            'discounts',
            'studentFees',
            'discountPolicies',
            'scholarshipCategoryId'
        ));
    }

    /**
     * Edit Student: discount add (AJAX). Validation + sibling/scholarship rule StoreStudentDiscountRequest mein
     */
    public function StoreStudentDiscount(StoreStudentDiscountRequest $request, $id)
    {
        $student = Student::findOrFail($id);
        $policy  = DiscountPolicy::with(['feeType', 'category'])->findOrFail($request->discount_policy_id);

        // Discount + open (unpaid / partial) fee rows recalculated together
        $updated  = 0;
        $discount = DB::transaction(function () use ($student, $policy, $request, &$updated) {
            $row = StudentDiscount::create([
                'student_id'         => $student->id,
                'discount_policy_id' => $policy->id,
                // per-student amount sirf fixed policy ke liye
                'amount'             => $policy->discount_type === 'fixed' ? $request->input('amount') : null,
                'remarks'            => $request->input('remarks'),
                'approved_by'        => auth()->id(),
                'status'             => 1,
            ]);

            $updated = app(BillingService::class)->recalcStudents([$student->id], $policy->fee_type_id ? (int) $policy->fee_type_id : null);

            return $row;
        });

        $catId = (new DiscountService())->scholarshipCategoryId();

        return response()->json([
            'success' => true,
            'message' => 'Discount added successfully.' . ($updated > 0 ? " {$updated} fee row(s) updated." : ''),
            'discount' => [
                'id'             => $discount->id,
                'policy'         => $policy->name,
                'type'           => $policy->policy_type,
                'fee_type'       => optional($policy->feeType)->name ?: 'All Fees',
                'value_label'    => $this->discountValueLabel($policy, $discount->amount),
                'remarks'        => $discount->remarks,
                'is_sibling'     => $policy->policy_type === 'sibling',
                'is_scholarship' => (new DiscountService())->isScholarship($policy, $catId),
            ],
        ]);
    }
    // End Method

    /**
     * Edit Student: discount remove (AJAX). Bani hui fee rows apna stored discount rakhti hain
     */
    public function DeleteStudentDiscount($id, $discount)
    {
        $row = StudentDiscount::with('discountPolicy')->where('student_id', $id)->where('id', $discount)->firstOrFail();

        // Removing the discount recalculates the open (unpaid / partial) rows of its fee type; paid rows keep what they had
        $updated = DB::transaction(function () use ($row, $id) {
            $feeTypeId = optional($row->discountPolicy)->fee_type_id;
            $row->delete();

            return app(BillingService::class)->recalcStudents([(int) $id], $feeTypeId ? (int) $feeTypeId : null);
        });

        return response()->json(['success' => true, 'message' => 'Discount removed successfully.' . ($updated > 0 ? " {$updated} fee row(s) updated." : '')]);
    }
    // End Method

    private function discountValueLabel(DiscountPolicy $policy, $studentAmount = null): string
    {
        if ($policy->discount_type === 'percentage') {
            return rtrim(rtrim(number_format($policy->discount_value, 2), '0'), '.') . '%';
        }

        return 'Rs ' . number_format($studentAmount ?: $policy->discount_value);
    }

    /**
     * 7. ATOMIC TRANSACTION: Update Student Record, Parent Profile & Enrollment Sync Matrix
     */
    public function UpdateStudent(UpdateStudentRequest $request, $id)
    {
        DB::beginTransaction();

        try {
            // 1. Fetch Core Records using strict Primary Keys
            $student       = Student::findOrFail($id);
            $studentUser   = User::findOrFail($student->user_id);
            $parentProfile = ParentProfile::findOrFail($student->parent_id);

            // Fetch Current Active Academic Session Mapping
            $activeYear = AcademicYear::where('is_current', 1)->first();
            if (!$activeYear) {
                throw new Exception("Active Academic Year setting configuration table entry is missing.");
            }
            $academic_year_id = $activeYear->id;

            // 2. Class, Section, Group fallback from existing enrollment if not present in request
            $currentEnrollment = Enrollment::where('student_id', $student->id)
                ->where('academic_year_id', $academic_year_id)
                ->first();

            $classId   = $request->input('class_id', $currentEnrollment->class_id ?? null);
            $sectionId = $request->input('section_id', $currentEnrollment->section_id ?? null);
            $groupId   = $request->input('group_id', $currentEnrollment->group_id ?? null);
            $groupId   = $this->resolveStudentGroup($classId, $sectionId, $groupId); // T372: grouped class = default, baqi class = null

            // Admission No permanent hai — edit par kabhi change nahi hota (request value trust nahi karte)
            $admission_no        = $student->admission_no;

            // Roll No: sirf tab naya banta hai jab class/section/group badle (server-side), request ki roll value trust nahi karte
            $customNumericRollNo = $currentEnrollment->roll_no ?? null;
            $placementChanged = !$currentEnrollment
                || (string) $classId   !== (string) $currentEnrollment->class_id
                || (string) $sectionId !== (string) $currentEnrollment->section_id
                || (string) $groupId   !== (string) $currentEnrollment->group_id;

            if ($placementChanged && !empty($classId)) {
                $classModel   = SchoolClass::find($classId);
                $sectionModel = Section::find($sectionId);
                $groupModel   = Group::find($groupId);
                if (!$classModel) {
                    throw new Exception("Class configuration not found.");
                }

                // old roll format (class-section-seq), kept for reference:
                // [$classCode, $sectionChar, $groupCode, $rollMaxSeq] = $this->buildRollSequence($classModel, $sectionModel, $groupModel, $academic_year_id);
                // $seqStr = str_pad($rollMaxSeq + 1, 2, '0', STR_PAD_LEFT);
                // $customNumericRollNo = $groupCode
                //     ? "{$classCode}-{$groupCode}-{$sectionChar}-{$seqStr}"
                //     : "{$classCode}-{$sectionChar}-{$seqStr}";

                // T358 R0 first version (roll kept when already YY + 4-digit serial), replaced:
                // if (!$currentEnrollment || !Enrollment::isNewRollNo($activeYear, $currentEnrollment->roll_no)) {
                //     $customNumericRollNo = Enrollment::nextRollNo($activeYear);
                //     ...
                // }

                // T358 R0 (rev 2): roll depends on class + section only. Same prefix (YY + class code + section digit) = keep the roll
                // (a group change alone keeps it); a different class / section, or an old-format roll, gets a new one
                $rollPrefix = Enrollment::rollPrefix($activeYear, $classModel, $sectionModel);
                if (!$currentEnrollment || !Enrollment::hasRollPrefix($currentEnrollment->roll_no, $rollPrefix)) {
                    $customNumericRollNo = Enrollment::nextRollNo($activeYear, $classModel, $sectionModel);
                    $rollAttempt = 0;
                    while (Enrollment::withTrashed()->where('academic_year_id', $academic_year_id)->where('roll_no', $customNumericRollNo)->exists()) {
                        if (++$rollAttempt >= 50) {
                            throw new Exception("Roll No generate nahi ho saka — 50 attempts ke baad bhi free number nahi mila.");
                        }
                        $customNumericRollNo = Enrollment::nextRollNo($activeYear, $classModel, $sectionModel, (int) substr($customNumericRollNo, 5));
                    }
                }
            }

            // =================================================================
            // TRACK LAYER A: UPDATE PARENT / GUARDIAN STRUCTURAL PROFILE
            // =================================================================
            $fatherCnicClean = trim($request->father_cnic);
            $relinkedToSibling = false;

            if (!empty($fatherCnicClean)) {
                $cnicConflict = ParentProfile::where('father_cnic', $fatherCnicClean)
                    ->where('id', '!=', $parentProfile->id)
                    ->first();

                if ($cnicConflict) {
                    // Sibling scenario — re-parent this student under the existing profile
                    $parentProfile = $cnicConflict;
                    // Sirf student relink hoga — dusre parent ka profile/files touch nahi honge
                    $relinkedToSibling = true;
                } else {
                    $parentUser = User::find($parentProfile->user_id);
                    if ($parentUser) {
                        // Guardian email stays optional — never force-fill
                        $guardianEmail = $request->filled('guardian_email')
                            ? strtolower(trim($request->guardian_email))
                            : $parentUser->email;

                        $parentUserUpdateData = [
                            'name'     => $request->father_name ?? $parentUser->name,
                            'username' => $fatherCnicClean,
                            'email'    => $guardianEmail,
                        ];

                        // Guardian password sirf tab update hoga jab form se naya diya jaye
                        if ($request->filled('guardian_password')) {
                            $parentUserUpdateData['password'] = Hash::make($request->guardian_password);
                        }

                        $parentUser->update($parentUserUpdateData);
                    }
                }
            }

            // Purani files naya save hone ke BAAD delete hongi (commit ke baad, jo naye record mein use nahi ho rahi)
            // Sibling relink par parent files/profile touch nahi hote — in values se neeche delete loops no-op rahenge
            $oldParentPhotos = [];
            $oldCnicFiles = [];
            $fatherPhoto = $motherPhoto = $guardianPhoto = null;
            $fCnicFront = $fCnicBack = $mCnicFront = $mCnicBack = null;

            if (!$relinkedToSibling) {
                $oldParentPhotos = [$parentProfile->father_photo, $parentProfile->mother_photo, $parentProfile->guardian_photo];
                $oldCnicFiles = [$parentProfile->father_cnic_front, $parentProfile->father_cnic_back, $parentProfile->mother_cnic_front, $parentProfile->mother_cnic_back];
            }
            $oldStudentPhoto = $student->photo;

            if (!$relinkedToSibling) {
                // Document Processing Streams with structural preservation layout
                $fatherPhoto = $parentProfile->father_photo;
                if ($request->hasFile('father_photo')) {
                    $fatherPhoto = $this->imageService->upload($request->file('father_photo'), 'uploads/parents');
                }

                $motherPhoto = $parentProfile->mother_photo;
                if ($request->hasFile('mother_photo')) {
                    $motherPhoto = $this->imageService->upload($request->file('mother_photo'), 'uploads/parents');
                }

                if ($request->input('is_guardian') === 'father') {
                    $guardianPhoto = $fatherPhoto;
                } elseif ($request->input('is_guardian') === 'mother') {
                    $guardianPhoto = $motherPhoto;
                } else {
                    $guardianPhoto = $request->hasFile('guardian_photo')
                        ? $this->imageService->upload($request->file('guardian_photo'), 'uploads/parents')
                        : $parentProfile->guardian_photo;
                }

                $fCnicFront = $request->hasFile('father_cnic_front') ? $this->imageService->upload($request->file('father_cnic_front'), 'uploads/documents') : $parentProfile->father_cnic_front;
                $fCnicBack  = $request->hasFile('father_cnic_back')  ? $this->imageService->upload($request->file('father_cnic_back'), 'uploads/documents')  : $parentProfile->father_cnic_back;
                $mCnicFront = $request->hasFile('mother_cnic_front') ? $this->imageService->upload($request->file('mother_cnic_front'), 'uploads/documents') : $parentProfile->mother_cnic_front;
                $mCnicBack  = $request->hasFile('mother_cnic_back')  ? $this->imageService->upload($request->file('mother_cnic_back'), 'uploads/documents')  : $parentProfile->mother_cnic_back;

                $parentProfile->update([
                    'father_name'       => $request->father_name ?? $parentProfile->father_name,
                    'father_phone'      => $request->father_phone ?? $parentProfile->father_phone,
                    'father_photo'      => $fatherPhoto,
                    'mother_name'       => $request->mother_name ?? $parentProfile->mother_name,
                    'mother_phone'      => $request->mother_phone ?? $parentProfile->mother_phone,
                    'mother_photo'      => $motherPhoto,
                    'is_guardian'       => $request->is_guardian ?? $parentProfile->is_guardian,
                    'guardian_name'     => $request->guardian_name ?? $parentProfile->guardian_name,
                    'guardian_relation' => $request->guardian_relation ?? $parentProfile->guardian_relation,
                    'guardian_phone'    => $request->guardian_phone ?? $parentProfile->guardian_phone,
                    'guardian_email'    => $request->filled('guardian_email') ? $request->guardian_email : $parentProfile->guardian_email,
                    'guardian_address'  => $request->guardian_address ?? $parentProfile->guardian_address,
                    'guardian_photo'    => $guardianPhoto,
                    'father_cnic'       => !empty($fatherCnicClean) ? $fatherCnicClean : $parentProfile->father_cnic,
                    'father_cnic_front' => $fCnicFront,
                    'father_cnic_back'  => $fCnicBack,
                    'mother_cnic'       => $request->mother_cnic ?? $parentProfile->mother_cnic,
                    'mother_cnic_front' => $mCnicFront,
                    'mother_cnic_back'  => $mCnicBack,
                ]);
            }

            // =================================================================
            // TRACK LAYER B: UPDATE STUDENT AUTH ACCOUNT
            // =================================================================
            $studentUserUpdateData = [
                'name'     => $request->first_name . ' ' . $request->last_name,
                'username' => $admission_no,
                // email intentionally untouched — student has no email field on the form,
                // matching Store's behaviour (always null, never fabricated)
            ];

            if ($request->filled('password')) {
                $studentUserUpdateData['password'] = Hash::make($request->password);
            }

            $studentUser->update($studentUserUpdateData);

            // =================================================================
            // TRACK LAYER C: UPDATE STUDENT PROFILE DATABASE CORE RECORD
            // =================================================================
            $studentPhoto = $student->photo;
            if ($request->hasFile('student_photo')) {
                $studentPhoto = $this->imageService->upload($request->file('student_photo'), 'uploads/students');
            }

            $student->update([
                'parent_id'        => $parentProfile->id,
                'admission_no'     => $admission_no,
                'roll_number'      => $customNumericRollNo,
                'first_name'       => $request->first_name,
                'last_name'        => $request->last_name,
                'gender'           => $request->gender,
                'date_of_birth'    => $request->date_of_birth,
                'admission_date'   => $request->admission_date,
                'category_id'      => $request->category_id,
                'house_id'         => $request->house_id,
                'religion'         => $request->religion,
                'caste'            => $request->caste,
                'blood_group'      => $request->blood_group,
                'height'           => $request->height,
                'weight'           => $request->weight,
                'measurement_date' => $request->measurement_date,
                'photo'            => $studentPhoto,
                'medical_history'  => $request->medical_history,
            ]);

            // =================================================================
            // TRACK LAYER D: SYNCHRONIZE ACTIVE ENROLLMENT HISTORY ENTRY
            // =================================================================
            // School Left enrollment edit se wapas Active na ho (SLC cancel hi wapas laata hai)
            $keepLeft = $currentEnrollment && (int) $currentEnrollment->enroll_status === Enrollment::STATUS_LEFT;
            if (!empty($classId)) {
                Enrollment::updateOrCreate(
                    [
                        'student_id'       => $student->id,
                        'academic_year_id' => $academic_year_id,
                    ],
                    [
                        'class_id'      => $classId,
                        'section_id'    => $sectionId,
                        'group_id'      => $groupId,
                        'roll_no'       => $customNumericRollNo,
                        // old: 'enroll_status' => 1,
                        'enroll_status' => $keepLeft ? Enrollment::STATUS_LEFT : 1,
                    ]
                );
            }

            DB::commit();

            foreach (array_unique(array_filter($oldParentPhotos)) as $oldFile) {
                if (!in_array($oldFile, [$fatherPhoto, $motherPhoto, $guardianPhoto], true)) {
                    $this->imageService->delete($oldFile, 'uploads/parents');
                }
            }
            foreach (array_unique(array_filter($oldCnicFiles)) as $oldFile) {
                if (!in_array($oldFile, [$fCnicFront, $fCnicBack, $mCnicFront, $mCnicBack], true)) {
                    $this->imageService->delete($oldFile, 'uploads/documents');
                }
            }
            if ($oldStudentPhoto && $oldStudentPhoto !== $studentPhoto) {
                $this->imageService->delete($oldStudentPhoto, 'uploads/students');
            }

            return redirect()->route('students.index')
                ->with('toastr-success', 'Records updated successfully!');
        } catch (Exception $e) {
            DB::rollback();
            return redirect()->back()
                ->withInput()
                ->with('toastr-error', 'Database Layer Update Exception: ' . $e->getMessage());
        }
    }
    // End Method
    /**
     * 8. ADMIN ADMISSION PANEL: Approve or Reject Pending Student Entry
     */
    public function ApproveAdmission(Request $request, $id)
    {
        // 🔒 Route middleware (can:manage-students) already protect kar raha hai — yahan dobara check nahi chahiye

        // Existing / imported student: approve par fee rows na banen (default OFF = naye admission jaisa purana behaviour)
        $request->validate(['skip_fees' => 'nullable|boolean']);
        $skipFees = $request->boolean('skip_fees');

        DB::beginTransaction();
        try {
            $student = Student::findOrFail($id);
            $action = $request->input('action');

            // School Left student ka status yahan se nahi badalta (SLC cancel se wapas aata hai)
            if ((int) $student->status === Student::STATUS_LEFT) {
                DB::rollback();
                return response()->json(['success' => false, 'message' => 'This student has left the school (SLC issued). Cancel the SLC to restore the student.'], 422);
            }

            // Live enrollment (history rows 2/3 kabhi nahi); Passed Out ya enrollment na mile to kuch write na ho
            $enrollment = $this->liveEnrollment($student->id);
            if (!$enrollment) {
                DB::rollback();
                return response()->json(['success' => false, 'message' => 'No enrollment found in the current session. Status not changed.'], 422);
            }
            if ((int) $enrollment->enroll_status === 5) {
                DB::rollback();
                return response()->json(['success' => false, 'message' => 'This student has Passed Out. Status cannot be changed here (use Student Promotion Undo if needed).'], 422);
            }

            // T400: sirf Pending (naya / import) student ko first-month due date rule milta hai, Inactive se wapas aane wale ko nahi
            $wasPending = (int) $student->status === Student::STATUS_PENDING;

            // 1. Student Status Update
            $student->status = ($action === 'approve') ? 1 : 0;
            $student->save();

            // 2. Student's linked User account update
            if ($student->user) {
                $student->user()->update(['status' => ($action === 'approve') ? 1 : 0]);
            }

            // 3. Parent's linked User account bhi activate karo (approve hone par)
            if ($action === 'approve' && $student->parent && $student->parent->user) {
                $student->parent->user()->update(['status' => 1]);
            }

            // 4. Enrollment Status Update
            if ($enrollment) {
                $enrollment->update(['enroll_status' => ($action === 'approve') ? 1 : 0]);
            }

            // 💰 5. Approve hone pe baaki (recurring) fee types generate karo
            $feeWarning = null; // T358: class + session ka fee structure hi na ho to approve chalta hai, bas warning milti hai
            // old: if ($action === 'approve' && $enrollment) {
            if ($action === 'approve' && $enrollment && !$skipFees) {
                $feeStructures = FeeStructure::with('feeType')
                    ->where('school_class_id', $enrollment->class_id)
                    ->where('academic_year_id', $enrollment->academic_year_id)
                    ->get();

                // Fee rows ab sirf BillingService se: recurring = is mahine ki rows (generateFeesForMonth), one-time = createFeeRow()
                $billingSetting = BillingSetting::with('academicYear')->where('academic_year_id', $enrollment->academic_year_id)->first();

                if ($feeStructures->isEmpty()) {
                    $className  = $enrollment->schoolClass->name ?? ('#' . $enrollment->class_id);
                    $feeWarning = 'approved, but no fee structure for ' . $className . ' - fees not generated';
                } elseif (!$billingSetting) {
                    $feeWarning = 'approved, but fees not generated: save Billing Settings for this academic year first';
                } else {
                    $billing = app(BillingService::class);
                    $month   = now()->format('Y-m');

                    // 1. Current month recurring rows (same path as Generate Now, only this student)
                    $generated = $billing->generateFeesForMonth($billingSetting, $month, null, [$student->id]);
                    if (!empty($generated['note'])) {
                        $feeWarning = 'approved, but monthly fees not generated: ' . lcfirst($generated['note']);
                    }

                    // 2. One-time rows (Admission Fees etc.): once per student per fee type; Billing never generates one-time fees
                    $alreadyAssignedTypeIds = StudentFees::where('student_id', $student->id)
                        ->pluck('fee_type_id')
                        ->toArray();

                    // One-time rows due date: this month's due day from Billing Settings (fallback 10, capped to days in month), same as BillingService monthly rows
                    $approveMonthStart = \Carbon\Carbon::parse($month . '-01')->startOfMonth();
                    $approveDueDate    = $approveMonthStart->copy()->day(min((int) ($billingSetting->fee_due_day ?: 10), $approveMonthStart->daysInMonth));

                    foreach ($feeStructures as $fs) {
                        $frequency = $fs->feeType->frequency ?? 'monthly';

                        if ($frequency !== 'one_time' || ($fs->feeType && $fs->feeType->is_per_student) || in_array($fs->fee_type_id, $alreadyAssignedTypeIds)) {
                            continue;
                        }

                        $studentDiscounts = $billing->activeDiscounts(collect([$student->id]), $fs)->get($student->id);

                        $billing->createFeeRow([
                            'fee_structure_id' => $fs->id,
                            'student_id'       => $student->id,
                            'fee_type_id'      => $fs->fee_type_id,
                            'amount'           => $fs->amount,
                            // 'due_date'      => $fs->due_date, // old: structure date (e.g. 10 Aug); now this month's Billing Settings due day, like the monthly rows
                            'due_date'         => $approveDueDate->toDateString(),
                            'period'           => $month,
                        ], $studentDiscounts, $fs);

                        $alreadyAssignedTypeIds[] = $fs->fee_type_id; // same fee type twice in one class = one row
                    }

                    // T400: new (Pending) student approved after this month's due day: first due date = today + validity days,
                    // so no late fee / overdue / Defaulter on approval day. Moves this month's unpaid rows (monthly + admission) together.
                    $voucherService = app(FeeVoucherService::class);
                    if ($wasPending && $approveDueDate->toDateString() < today()->toDateString()) {
                        $voucherService->extendDueDate($student->id, $month, $this->firstDueDate($approveDueDate->toDateString(), $billingSetting));
                    }

                    // New rows: an existing voucher of this month that does not list them is refreshed / reactivated
                    // old: $voucherService = app(FeeVoucherService::class); (moved up, needed before extendDueDate)
                    $voucherService->syncWithNewRows([$student->id], $month);

                    // No voucher for this month yet (and the student has open rows): create it, same service as Generate Now
                    if ($billingSetting->academicYear && $billingSetting->academicYear->is_current
                        && !FeeVoucher::where('student_id', $student->id)->where('period', $month)->exists()) {
                        try {
                            $voucherService->generate($student, $month);
                        } catch (\Illuminate\Validation\ValidationException $e) {
                            // nothing payable (e.g. 100% waiver): no voucher
                        }
                    }
                }
            }

            $msg = ($action === 'approve') ? 'Account Activated Successfully.' : 'Account Deactivated.';
            if ($action === 'approve' && $skipFees) {
                $msg .= ' (Fees not generated: existing student)';
            }

            DB::commit();
            $counts = $this->studentCounts();
            return response()->json([
                'status' => ($action === 'approve' ? 1 : 0),
                'message' => $msg . ($feeWarning ? ' (' . ucfirst($feeWarning) . ')' : ''), // old: 'message' => $msg,
                'fee_warning' => $feeWarning,
                // old: 'activeCount' / 'inactiveCount' (sirf 0) / 'pendingCount' alag alag queries; ab page jaisi ek hi gintee
                'activeCount' => $counts['active'],
                'inactiveCount' => $counts['inactive'],
                'pendingCount' => $counts['pending'],
                'leftCount' => $counts['left'],
            ]);
        } catch (Exception $e) {
            DB::rollback();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
    // End Method

    // T358 R3: approve several Pending students at once. Each student goes through the existing ApproveAdmission() (own transaction,
    // login activation + recurring fee generation unchanged); a student that is not Pending or fails is reported, never silently skipped.
    public function BulkApproveAdmission(Request $request)
    {
        $request->validate([
            'ids'   => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
            'skip_fees' => 'nullable|boolean',
        ], [
            'ids.required' => 'Select at least one pending student.',
            'ids.max'      => 'You can approve at most 500 students at once.',
        ]);

        set_time_limit(0);

        $approved = 0;
        $skipped  = []; // [name, reason]
        $warnings = []; // approved but fees not generated: [name, reason]
        foreach (array_unique($request->input('ids')) as $id) {
            $student = Student::find($id);
            if (!$student) {
                $skipped[] = ['name' => '#' . $id, 'reason' => 'Student not found'];
                continue;
            }
            $name = trim($student->first_name . ' ' . $student->last_name);
            if ((int) $student->status !== 2) {
                $skipped[] = ['name' => $name, 'reason' => 'skipped: not pending'];
                continue;
            }

            // old: $this->ApproveAdmission(new Request(['action' => 'approve']), $student->id);
            $response = $this->ApproveAdmission(new Request(['action' => 'approve', 'skip_fees' => $request->boolean('skip_fees')]), $student->id);
            if ($response->getStatusCode() === 200) {
                $approved++;
                $ok = $response->getData(true);
                if (!empty($ok['fee_warning'])) {
                    $warnings[] = ['name' => $name, 'reason' => $ok['fee_warning']];
                }
            } else {
                $data = $response->getData(true);
                $skipped[] = ['name' => $name, 'reason' => isset($data['message']) ? $data['message'] : 'Approve failed'];
            }
        }

        $counts = $this->studentCounts();
        return response()->json([
            'approved'      => $approved,
            'skipped'       => $skipped,
            'warnings'      => $warnings,
            'activeCount'   => $counts['active'],
            'inactiveCount' => $counts['inactive'],
            'pendingCount'  => $counts['pending'],
            'leftCount'     => $counts['left'],
        ]);
    }
    // End Method

    public function StudentStatus($id)
    {
        $student = Student::findOrFail($id);

        // School Left student ka status yahan se nahi badalta (SLC cancel se wapas aata hai)
        if ((int) $student->status === Student::STATUS_LEFT) {
            return response()->json(['success' => false, 'message' => 'This student has left the school (SLC issued). Cancel the SLC to restore the student.'], 422);
        }

        // Live enrollment (history rows 2/3 kabhi nahi); Passed Out ya enrollment na mile to kuch write na ho
        $enrollment = $this->liveEnrollment($student->id);
        if (!$enrollment) {
            return response()->json(['success' => false, 'message' => 'No enrollment found in the current session. Status not changed.'], 422);
        }
        if ((int) $enrollment->enroll_status === 5) {
            return response()->json(['success' => false, 'message' => 'This student has Passed Out. Status cannot be changed here (use Student Promotion Undo if needed).'], 422);
        }

        // Toggle logic: 1 to 0, or 0 to 1
        $newStatus = $student->status == 1 ? 0 : 1;

        // 1. Update Student Status
        $student->status = $newStatus;
        $student->save();

        // 2. Update Linked User Status (Bulletproof sync)
        if ($student->user) {
            $student->user()->update(['status' => $newStatus]);
        }

        // 3. Update Enrollment Status (Optional but recommended for consistency)
        if ($enrollment) {
            $enrollment->update(['enroll_status' => $newStatus]);
        }

        $counts = $this->studentCounts();
        return response()->json([
            'status' => $newStatus,
            'message' => 'Status Updated & Synchronized Successfully!',
            // old: 'inactiveCount' sirf status 0 (page 0+2 dikhata tha); ab page jaisi ek hi gintee
            'activeCount' => $counts['active'],
            'inactiveCount' => $counts['inactive'],
            'pendingCount' => $counts['pending'],
            'leftCount' => $counts['left'],
        ]);
    }
    // Live enrollment: class ki session (gap = pichla) ya current/agla session; Promoted/Detained (2/3) history kabhi nahi
    private function liveEnrollment(int $studentId): ?Enrollment
    {
        $current = AcademicYear::find(AcademicYear::getActiveSessionId());
        if (!$current || !$current->start_date) {
            return null;
        }

        return Enrollment::where('student_id', $studentId)
            ->whereIn('enroll_status', [0, 1, 5])
            ->where(fn($q) => $q->where(fn($q2) => AcademicYear::whereClassSession($q2))
                ->orWhereIn('academic_year_id', AcademicYear::whereDate('start_date', '>=', $current->start_date->toDateString())->select('id')))
            ->latest('id')
            ->first();
    }

    // 1. Trash List
    public function StudentTrash()
    {
        // old: $trashedStudents = Student::onlyTrashed()->latest()->get();
        // T356: roll no of the latest enrollment (enrollment may be soft-deleted too, so withTrashed)
        // old: $trashedStudents = Student::onlyTrashed()
        //     ->with(['enrollments' => fn($q) => $q->withTrashed()->orderByDesc('id')])
        //     ->latest()->get();
        // Trash search (name, admission no, roll no): server-side LIKE + pagination
        $keyword = trim((string) request('keyword', ''));
        $trashedStudents = Student::onlyTrashed()
            ->with(['enrollments' => fn($q) => $q->withTrashed()->orderByDesc('id')])
            ->when(mb_strlen($keyword) >= 2, function ($q) use ($keyword) {
                $like = '%' . addcslashes($keyword, '\\%_') . '%';
                $q->where(function ($w) use ($like) {
                    $w->where('first_name', 'like', $like)
                      ->orWhere('last_name', 'like', $like)
                      ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like])
                      ->orWhere('admission_no', 'like', $like)
                      ->orWhereHas('enrollments', fn($e) => $e->withTrashed()->where('roll_no', 'like', $like));
                });
            })
            ->latest()->paginate(25)->withQueryString();
        return view('admin.students.trash', compact('trashedStudents', 'keyword'));
    }

    // 2. Soft Delete
    public function StudentDestroy($id)
    {
        Student::findOrFail($id)->delete();
        return redirect()->route('students.index')
            ->with('toastr-success', 'Student moved to trash.');
    }

    // 3. Restore
    public function StudentRestore($id)
    {
        Student::withTrashed()->findOrFail($id)->restore();
        return redirect()->route('students.trash')
            ->with('toastr-success', 'Student restored successfully.');
    }

    // 4. Force Delete
    public function StudentForceDelete($id)
    {
        try {
            // 1. Student ko trash mein se dhoondein
            $student = Student::onlyTrashed()->findOrFail($id);

            // 2. Agar koi User account linked hai to usay handle karein
            if ($student->user_id) {
                $user = User::find($student->user_id);
                if ($user) {
                    if (method_exists($user, 'forceDelete')) {
                        $user->forceDelete();
                    } else {
                        $user->delete();
                    }
                }
            }

            // 3. File cleanup (Student ki profile photo)
            $this->imageService->delete($student->photo, 'uploads/students');

            // 4. Student permanently delete karein
            $student->forceDelete();

            return redirect()->route('students.trash')
                ->with('toastr-success', 'Student and associated data permanently deleted.');
        } catch (\Exception $e) {
            return redirect()->route('students.trash')
                ->with('toastr-error', 'Something went wrong: ' . $e->getMessage());
        }
    }

    /**
     * Admission No generate karta hai: {PREFIX}-{YEAR}-{SEQUENCE}
     * Ye poore school ka global sequence hai (class/section se independent),
     * aur hamesha permanent rehta hai — kabhi dobara generate/reset nahi hota.
     */
    private function buildAdmissionSequence(string $sessionName): array
    {
        // T384: lockForUpdate = StoreStudent ki transaction mein do saves ek saath hon to doosra pehle ke commit tak ruke
        // (preview par transaction nahi hoti, lock foran chhoot jata hai)
        // old: $siteSetting = SiteSetting::first();
        $siteSetting = SiteSetting::lockForUpdate()->first();
        $prefix = $siteSetting->admission_prefix ?? 'SCH';
        $yearPart = explode('-', trim($sessionName))[0]; // "2026-2027" -> "2026"

        // T384: withTrashed (trash wale ka number bhi gina jata hai, preview aur save same number dikhayen) + locking read
        // old: $maxSeq = Student::where('admission_no', 'like', $prefix . '-' . $yearPart . '-%')
        $maxSeq = Student::withTrashed()->where('admission_no', 'like', $prefix . '-' . $yearPart . '-%')
            ->lockForUpdate()
            ->selectRaw("MAX(CAST(SUBSTRING_INDEX(admission_no, '-', -1) AS UNSIGNED)) as max_seq")
            ->value('max_seq') ?? 0;

        // old: return [$prefix, $yearPart, $maxSeq];
        return [$prefix, $yearPart, (int) $maxSeq];
    }

    // old roll format, kept for reference (T358 R0: no longer called, new rolls use Enrollment::nextRollNo())
    /**
     * Roll No generate karta hai: {ClassCode}-[{GroupCode}-]{SectionChar}-{Sequence}
     * Sequence hamesha class+section+group+session ke combination ke andar hi unique hai —
     * naye session mein automatically 1 se restart ho jata hai (kyun ke academic_year_id filter lagta hai).
     */
    private function buildRollSequence($classModel, $sectionModel, $groupModel, $academicYearId): array
    {
        $classCode = preg_replace('/[^A-Z0-9]/', '', strtoupper($classModel->roll_code)); // e.g. "10", "MONT", "KG1" (sirf alnum)
        $sectionChar = $sectionModel ? strtoupper(substr(trim($sectionModel->name), 0, 1)) : 'A';
        $groupCode = $groupModel ? strtoupper(trim($groupModel->group_code ?? $groupModel->name)) : null;

        // Prefix pattern jis se maxSeq nikalna hai (group ke sath ya bina)
        $pattern = $groupCode
            ? $classCode . '-' . $groupCode . '-' . $sectionChar . '-%'
            : $classCode . '-' . $sectionChar . '-%';

        $maxSeq = Enrollment::where('class_id', $classModel->id)
            ->where('section_id', $sectionModel->id ?? null)
            ->where('academic_year_id', $academicYearId)
            ->where('roll_no', 'like', $pattern)
            ->selectRaw("MAX(CAST(SUBSTRING_INDEX(roll_no, '-', -1) AS UNSIGNED)) as max_seq")
            ->value('max_seq') ?? 0;

        return [$classCode, $sectionChar, $groupCode, $maxSeq];
    }
}
