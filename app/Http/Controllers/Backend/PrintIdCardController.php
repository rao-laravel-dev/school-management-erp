<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\IdCardTemplate;
use App\Models\SchoolClass;
use App\Models\Section;
use Illuminate\Http\Request;

class PrintIdCardController extends Controller
{
    public function index()
    {
        $classes = SchoolClass::where('status', 1)->get();
        $templates = IdCardTemplate::where('status', 1)->get()
            ->filter(fn ($t) => auth()->user()->can('access-id-card-design-' . $t->design)) // only designs this user may print
            ->values();

        return view('admin.id_card_template.print', compact('classes', 'templates'));
    }

    public function getSectionsByClass($classId)
    {
        $sections = Section::whereHas('schoolClasses', function ($q) use ($classId) {
            $q->where('school_class_id', $classId);
        })->get(['id', 'name']);

        // Fallback: agar Section->SchoolClass relation direct hai
        if ($sections->isEmpty()) {
            $sections = Section::where('school_class_id', $classId)->get(['id', 'name']);
        }

        return response()->json($sections);
    }

    // naya method — students list AJAX
    public function getStudents($classId, $sectionId)
    {
        $sessionId = $this->getActiveSessionId();
        // old: Enrollment::with('student') (T346: parent loaded for the Father Name column)
        $enrollments = Enrollment::with('student.parent')
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->when($sessionId, fn($q) => $q->where('academic_year_id', $sessionId)) // promote ke baad purane saal ki row na aaye
            ->where('enroll_status', '!=', Enrollment::STATUS_LEFT) // School Left student ka ID card nahi
            ->whereHas('student') // soft-deleted student wali enrollment skip (warna null crash)
            // old: ->orderByDesc('student_id') // naya registered student sab se upar (students.id = registration order)
            ->get()
            ->sortBy('roll_no', SORT_NATURAL) // T346: roll no ascending (roll_no is a string, natural order: 2 before 10), same as Marksheet / Report Card lists
            ->values();

        $students = $enrollments->map(function ($enrollment) {
            $student = $enrollment->student;
            return [
                'enrollment_id' => $enrollment->id,
                'admission_no'  => $student->admission_no,
                'name'          => trim($student->first_name . ' ' . $student->last_name),
                'roll_no'       => $enrollment->roll_no,
                'father_name'   => optional($student->parent)->father_name ?: '-',
                'photo'        => $student->photo_url, // accessor: storage + public dono paths check karta hai
            ];
        });

        return response()->json($students);
    }

    // update — ab poori class ki bajaye sirf selected enrollment_ids
    public function generate(Request $request)
    {
        $request->validate([
            'template_id'      => 'required|exists:id_card_templates,id',
            'enrollment_ids'   => 'required|array|min:1',
            'enrollment_ids.*' => 'exists:enrollments,id',
        ]);

        $template = IdCardTemplate::findOrFail($request->template_id);
        abort_unless($request->user()->can('access-id-card-design-' . $template->design), 403); // stale / tampered POST guard

        $sessionId = $this->getActiveSessionId();
        $enrollments = Enrollment::with(['student.parent', 'student.house', 'schoolClass', 'section'])
            ->whereIn('id', $request->enrollment_ids)
            ->when($sessionId, fn($q) => $q->where('academic_year_id', $sessionId)) // purane saal ki enrollment ka card nahi banta
            ->where('enroll_status', '!=', Enrollment::STATUS_LEFT) // School Left student ka card nahi banta
            ->whereHas('student') // soft-deleted student ka card nahi banta
            // old: ->orderByDesc('student_id') // print order = list order (newest registered first)
            ->get()
            ->sortBy('roll_no', SORT_NATURAL) // T346: print order = list order (roll no ascending)
            ->values();

        // Card "Valid" = active session ki dates (enrollment ka session nahi); null = view purana now() wala value dikhaye
        $activeYear = AcademicYear::where('is_current', 1)->first(['start_date', 'end_date']);
        $validSession = null;
        if ($activeYear && $activeYear->start_date && $activeYear->end_date) {
            $validSession = $activeYear->start_date->format('Y') === $activeYear->end_date->format('Y')
                ? $activeYear->start_date->format('Y')
                : $activeYear->start_date->format('Y') . '-' . $activeYear->end_date->format('y');
        }

        return view('admin.id_card_template.card', compact('template', 'enrollments', 'validSession'));
    }
    
}
