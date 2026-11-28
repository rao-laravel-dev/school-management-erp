<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ParentProfile;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SiteSetting;
use App\Models\Student;
use Carbon\Carbon;

// Marksheet / Report Card print designs: shared options, school branding, sample data for the live preview
class PrintDesignService
{
    public const DESIGNS = [
        'classic' => 'Classic (current layout)',
        'modern'  => 'Modern (colour band)',
        'formal'  => 'Formal (bordered, official)',
    ];

    public const ORIENTATIONS = [
        'portrait'  => 'Portrait',
        'landscape' => 'Landscape',
    ];

    public static function validHex($hex): bool
    {
        return is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1;
    }

    public static function design($template): string
    {
        return array_key_exists($template->design, self::DESIGNS) ? $template->design : 'classic';
    }

    public static function orientation($template): string
    {
        return $template->orientation === 'landscape' ? 'landscape' : 'portrait';
    }

    // School branding + colours for a print page: template colour wins, else the school theme colour
    public static function branding(SiteSetting $site, $template): array
    {
        $theme   = $site->theme;
        $primary = self::validHex($template->primary_color) ? strtolower($template->primary_color) : $theme['primary'];
        $accent  = self::validHex($template->accent_color) ? strtolower($template->accent_color) : $theme['accent'];

        return [
            'school_name'   => $site->school_name,
            'address'       => $site->address,
            'phone'         => $site->phone,
            'email'         => $site->email,
            'logo_url'      => $template->show_school_logo ? $site->logo_url : null,
            'signature_url' => $template->show_head_signature ? $site->principal_signature_url : null,
            'head_name'     => $template->show_head_signature ? $site->head_name : null,
            'head_title'    => $site->head_title ?: 'Principal',
            'stamp_url'     => $template->show_stamp ? $site->school_stamp_url : null,
            'primary'       => $primary,
            'accent'        => $accent,
            'on_primary'    => self::onSolid($primary),
        ];
    }

    // Text colour on a solid colour: white unless white has less than 3:1 contrast (same rule as the school theme / certificates)
    public static function onSolid(string $hex): string
    {
        $lin = function (string $pair): float {
            $c = hexdec($pair) / 255;
            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        $l = 0.2126 * $lin(substr($hex, 1, 2)) + 0.7152 * $lin(substr($hex, 3, 2)) + 0.0722 * $lin(substr($hex, 5, 2));

        return (1.05 / ($l + 0.05)) >= 3 ? '#ffffff' : SiteSetting::contrastText($hex);
    }

    // Division from percentage (60+ First, 45+ Second, 33+ Third); failed / no result = '-'. The database has no division column, so it is derived here
    public static function division($percentage, $status): string
    {
        if ($status !== 'Pass' || $percentage === null) {
            return '-';
        }
        $p = (float) $percentage;

        return $p >= 60 ? 'First' : ($p >= 45 ? 'Second' : ($p >= 33 ? 'Third' : '-'));
    }

    // Many subjects: CSS class that tightens rows so a sheet of the new designs still fits one page ('' = normal)
    // $extras = summary boxes / grade scale are on (they take ~20mm), so denser rows start with fewer subjects
    // $card = Report Card (T346): portrait lv1 / lv2 are off, cardFit() compacts by the real load (subjects + sections ON) instead;
    // measured: with lv1 / lv2 on top, 12 subjects looked worse than 13 (the lv jump) and fonts shrank before spacing
    public static function fitLevel(int $subjectCount, string $orientation, bool $extras = false, bool $card = false): string
    {
        // old: $limits = $orientation === 'landscape' ? [5, 8] : [10, 15];
        $limits = $orientation === 'landscape' ? ($extras ? [2, 4] : [5, 8]) : ($extras ? [7, 12] : [10, 15]);
        if ($card && $orientation !== 'landscape') {
            $limits = [PHP_INT_MAX, PHP_INT_MAX];
        }

        // 'ex' marks a sheet with the extra sections, for a few landscape-only compactions in base.blade.php
        // 'lv3' = landscape + extras + more than 12 subjects: smallest text, no photo
        $lv3 = ($extras && $orientation === 'landscape' && $subjectCount > 12) ? ' lv3' : '';

        return trim(($subjectCount > $limits[1] ? 'lv2' : ($subjectCount > $limits[0] ? 'lv1' : '')) . ($extras ? ' ex' : '') . $lv3);
    }

    // NOTE (T346, 27-11): for Modern / Formal the final level is set in the browser by print_report_card/print.blade.php (starts at full size, adds rcf1..rcf4 only while the card is taller
    // than one page); the class returned here is only the starting guess. Classic still uses this value as is.
    // Report Card only (T346 R2): extra compaction on top of fitLevel(). A report card is much taller than a marksheet (attendance, skills, remarks, summary...),
    // so the level follows the "load" = subjects + one unit for every optional section that is ON. Classes are cumulative:
    // '' (none) | 'rcf1' | 'rcf1 rcf2' | 'rcf1 rcf2 rcf3' | 'rcf1 rcf2 rcf3 rcf4'. CSS: print_report_card/designs/_card_body (Modern / Formal) and classic
    // $sheet (optional) = the sheet array of one student: with it only the sections that really print are counted (a card with no promotion / no grade scale /
    // 1 skill row is much shorter than the worst case). Without it every ON section is counted as if it had sample content.
    public static function cardFit(int $subjectCount, $template, $sheet = null): string
    {
        $sections = collect(['show_summary_boxes', 'show_grade_scale', 'show_attendance_summary', 'show_co_curricular', 'show_behavioral', 'show_class_teacher_remark', 'show_principal_remark', 'show_promotion_status'])
            ->filter(fn ($f) => !empty($template->{$f}))->count();
        $load = $subjectCount + $sections;
        // old: $level = $load >= 23 ? 4 : ($load >= 19 ? 3 : ($load >= 16 ? 2 : ($load >= 12 ? 1 : 0)));
        // old (T346 first relax): $level = $load >= 25 ? 4 : ($load >= 19 ? 3 : ($load >= 18 ? 2 : ($load >= 12 ? 1 : 0)));
        if (($template->design ?? 'classic') === 'classic') {
            // Classic keeps the old thresholds (its CSS has no spacing-first steps)
            $level = $load >= 23 ? 4 : ($load >= 19 ? 3 : ($load >= 16 ? 2 : ($load >= 12 ? 1 : 0)));
        } else {
            // Modern / Formal (measured by headless print, portrait): "need" in mm = subject rows (7.3mm each at full size) + the height of every section that prints.
            // Space left on one A4 page at full size = about 92mm (Formal has a slightly taller frame), so a card with up to ~8 subjects and a normal set of sections keeps the full-size layout (rcf0).
            // Steps: need > 92 = rcf1 (row padding only), > 140 = rcf2, > 150 = rcf3, > 195 = rcf4
            $on = fn ($f) => !empty($template->{$f});
            $grades = $sheet ? count($sheet['grades'] ?? []) : 1;
            $hasAtt = $sheet ? !empty($sheet['attendance']) : true;
            $hasPromotion = $sheet ? !empty($sheet['promotion']) : true;
            $skills = $sheet ? collect($sheet['skillMarks'] ?? []) : collect();
            $co = $sheet ? $skills->filter(fn ($s) => optional(optional($s->area)->category)->type === 'co_curricular')->count() : 2;
            $be = $sheet ? $skills->filter(fn ($s) => optional(optional($s->area)->category)->type === 'behavioral')->count() : 2;
            $rows = max($on('show_co_curricular') ? $co : 0, $on('show_behavioral') ? $be : 0); // the two skill tables sit side by side
            $need = $subjectCount * 7.3
                + ($on('show_summary_boxes') ? 6 : 0)
                + ($on('show_grade_scale') && $grades ? 15 : 0)
                + ($on('show_attendance_summary') && $hasAtt ? 12 : 0)
                + ($rows ? 4.3 + 5 * $rows : 0)
                + ($on('show_class_teacher_remark') ? 9.5 : 0)
                + ($on('show_principal_remark') ? 9.5 : 0)
                + ($on('show_promotion_status') && $hasPromotion ? 8 : 0);
            $level = $need > 195 ? 4 : ($need > 150 ? 3 : ($need > 140 ? 2 : ($need > 92 ? 1 : 0)));
            // landscape: the marks table (left column) decides, measured: 12+ subjects need at least rcf2, 17+ need rcf4 (Formal overflowed by 0.1mm / 4.8mm otherwise)
            if (($template->orientation ?? 'portrait') === 'landscape') {
                $level = max($level, $subjectCount >= 17 ? 4 : ($subjectCount >= 12 ? 2 : 0));
            }
        }

        return trim(implode(' ', array_slice(['rcf1', 'rcf2', 'rcf3', 'rcf4'], 0, $level)));
    }

    // Grade name for a percentage from the exam's marks_grades (same range rule as ResultController); '-' when no grade matches
    public static function gradeFor($percentage, $grades): string
    {
        // old: foreach ($grades as $g) { if ($percentage >= $g->min_percentage && $percentage <= $g->max_percentage) return $g->grade_name; }
        // (69.71 fell between C 60-69 and B 70-79 = '-'). Ranges are continuous: highest grade whose min_percentage <= percentage.
        foreach (collect($grades)->sortByDesc('min_percentage') as $g) {
            if ($percentage >= $g->min_percentage) {
                return $g->grade_name;
            }
        }

        return '-';
    }

    // Total marks of a printed sheet = max marks of the subject rows printed (T346 bug b: results.total_marks used to be every
    // scheduled subject, e.g. 500 for a student with 2 subjects); no numeric rows = the stored result total
    public static function sheetTotal($subjects, $result)
    {
        // old: ->map(fn ($m) => $m->max_marks ?? null) (theory only). T357 R2: combined theory + practical max when the subject has an evaluate() row
        $max = collect($subjects)->map(fn ($m) => isset($m->ev['max']) ? $m->ev['max'] : ($m->max_marks ?? null))->filter(fn ($v) => is_numeric($v));

        if ($max->isEmpty()) {
            return $result->total_marks ?? null;
        }

        $sum = $max->sum(fn ($v) => (float) $v);

        return fmod($sum, 1.0) == 0.0 ? (int) $sum : round($sum, 2);
    }

    // Position text "rank / students"; '-' when there is no rank
    public static function positionText($result, $totalStudents): string
    {
        $position = $result->position ?? null;

        return $position ? $position . ($totalStudents ? ' / ' . $totalStudents : '') : '-';
    }

    // Signature / head / school stamp missing in Site Settings? (for the hint on the template page)
    // Background / watermark of a template (T346). 'legacy' = whole page + 100% + a saved picture = the old CSS background path (print unchanged);
    // 'layer' = whole page as an <img> layer (opacity < 100, or a picture picked but not saved yet in the live preview);
    // 'table' = watermark behind the marks table, width = size % of the table
    public static function background($template): array
    {
        $url = $template->imageUrl('background_image');
        $position = ($template->background_position ?? 'full') === 'table' ? 'table' : 'full';
        $size = max(20, min(100, (int) ($template->background_size ?: 60)));
        $opacity = max(5, min(100, (int) ($template->background_opacity ?: 100)));
        $pending = $url && str_starts_with($url, 'data:');

        return [
            'url'      => $url,
            'position' => $position,
            'size'     => $size,
            'opacity'  => $opacity,
            'alpha'    => $opacity / 100,
            'legacy'   => $url && !$pending && $position === 'full' && $opacity === 100,
            'layer'    => $url && $position === 'full' && ($pending || $opacity < 100),
            'table'    => $url && $position === 'table',
        ];
    }

    public static function missingBranding(SiteSetting $site): bool
    {
        return !$site->principal_signature || !$site->head_name;
    }

    // [placeholder] tokens in the marksheet body text; parent names come from the parent profile
    public static function marksheetBody(?string $text, $student, $enrollment, $exam): ?string
    {
        if (!$text) {
            return null;
        }

        $parent = optional($student->parent);
        $tokens = [
            '[name]'          => $student->full_name ?? '-',
            '[father_name]'   => $parent->father_name ?: '-',
            '[mother_name]'   => $parent->mother_name ?: '-',
            '[admission_no]'  => $student->admission_no ?? '-',
            '[roll_number]'   => $enrollment->roll_no ?? '-',
            '[roll_no]'       => $enrollment->roll_no ?? '-',
            '[dob]'           => $student->date_of_birth ? Carbon::parse($student->date_of_birth)->format('d-m-Y') : '-',
            '[class]'         => $enrollment->schoolClass->name ?? '-',
            '[section]'       => $enrollment->section->name ?? '-',
            '[exam_name]'     => $exam->name ?? '-',
        ];

        // "Class [class]" + a class name that already has the word "Class" would print "Class Class 1 A": drop the typed word then
        if (stripos((string) ($enrollment->schoolClass->name ?? ''), 'class') !== false) {
            $text = preg_replace('/\bclass\s+(?=\[class\])/i', '', $text);
        }

        return str_replace(array_keys($tokens), array_values($tokens), $text);
    }

    public static function numberToWords($num): string
    {
        $num = (int) $num;
        if ($num == 0) {
            return 'Zero';
        }
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
            'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $words = '';
        if (intdiv($num, 1000) >= 1) {
            $words .= self::numberToWords(intdiv($num, 1000)) . ' Thousand ';
            $num %= 1000;
        }
        if (intdiv($num, 100) >= 1) {
            $words .= $ones[intdiv($num, 100)] . ' Hundred ';
            $num %= 100;
        }
        if ($num > 0) {
            if (!empty($words)) {
                $words .= 'And ';
            }
            $words .= $num < 20 ? $ones[$num] : $tens[intdiv($num, 10)] . (($num % 10) ? '-' . $ones[$num % 10] : '');
        }

        return trim($words);
    }

    // Live preview: one sample marksheet from unsaved fake records, nothing is read from or written to the DB (except the current session name)
    public static function sampleMarksheet($template): array
    {
        $student = (new Student)->forceFill([
            'id' => 1,
            'first_name' => 'Ali',
            'last_name' => 'Raza',
            'gender' => 'male',
            'admission_no' => 'GR-0001',
            'date_of_birth' => '2012-03-12',
        ]);
        $student->setRelation('parent', (new ParentProfile)->forceFill([
            'father_name' => 'Muhammad Raza',
            'mother_name' => 'Ayesha Raza',
        ]));

        $year = AcademicYear::where('is_current', 1)->first() ?: (new AcademicYear)->forceFill(['name' => '2026-27']);

        $enrollment = (new Enrollment)->forceFill(['roll_no' => '12', 'class_id' => 0]);
        $enrollment->setRelation('student', $student);
        $enrollment->setRelation('schoolClass', (new SchoolClass)->forceFill(['name' => 'Class 5']));
        $enrollment->setRelation('section', (new Section)->forceFill(['name' => 'A']));
        $enrollment->setRelation('academicYear', $year);

        $exam = (new Exam)->forceFill(['name' => 'Mid Term Exam']);
        $exam->setRelation('academicYear', $year);

        // old: Science 74 / 100 theory only. T357 R2: Science = Theory 52 / 75 (pass 25) + Practical 22 / 25 (pass 8), same 74 / 100, so the totals (500 / 417) stay the same
        // and the Design pages preview the wide Theory / Practical table
        $subjects = collect([['English', 78], ['Urdu', 85], ['Mathematics', 92], ['Science', 52], ['Islamiyat', 88]])
            ->map(function ($s) {
                $practical = $s[0] === 'Science';
                $mark = (object) [
                    'subject'        => (object) ['name' => $s[0]],
                    'marks_obtained' => $s[1],
                    'practical_marks' => $practical ? 22 : null,
                    'max_marks'      => $practical ? 75 : 100,
                    'passing_marks'  => $practical ? 25 : 33,
                    'practical_max_marks' => $practical ? 25 : null,
                    'practical_passing_marks' => $practical ? 8 : null,
                ];
                $mark->ev = [
                    'theory_max' => (float) $mark->max_marks, 'theory_got' => (float) $s[1], 'has_practical' => $practical,
                    'practical_max' => $practical ? 25.0 : 0.0, 'practical_got' => $practical ? 22.0 : 0.0,
                    'max' => $practical ? 100.0 : 100.0, 'obtained' => $practical ? 74.0 : (float) $s[1], 'failed' => false,
                ];

                return $mark;
            });

        $result = (object) [
            'total_marks'    => 500,
            'obtained_marks' => 417,
            'percentage'     => 83.4,
            'position'       => 3,
            'status'         => 'Pass',
            'grade'          => (object) ['grade_name' => 'A', 'remark' => 'Very Good'],
        ];

        return [
            'exam'   => $exam,
            'sheets' => collect([[
                'enrollment' => $enrollment,
                'student'    => $student,
                'result'     => $result,
                'subjects'   => $subjects,
                'body_text'  => self::marksheetBody($template->body_text, $student, $enrollment, $exam),
                'grades'     => collect([['A+', 90, 100], ['A', 80, 89.99], ['B', 70, 79.99], ['C', 60, 69.99], ['D', 50, 59.99], ['E', 33, 49.99], ['F', 0, 32.99]])
                    ->map(fn ($g) => (object) ['grade_name' => $g[0], 'min_percentage' => $g[1], 'max_percentage' => $g[2]]),
                'total_students' => 30,
                'has_practical'  => true, // T357 R2: the sample has one practical subject
            ]]),
        ];
    }

    // Live preview of a Report Card (T346 R2): the marksheet sample + attendance, skills and promotion; nothing is written to the DB
    public static function sampleReportCard($template): array
    {
        $base = self::sampleMarksheet($template);
        $exam = $base['exam'];
        $one = $base['sheets']->first();
        $enrollment = $one['enrollment'];
        $student = $one['student'];

        // same shape as PrintReportCardController::generate (max_marks / passing_marks / total_marks / grade_label per subject)
        $subjectMarks = $one['subjects']->map(function ($m) use ($one) {
            // old: round($m->marks_obtained / $m->max_marks * 100, 2) (theory only; now combined theory + practical)
            $pct = round($m->ev['obtained'] / $m->ev['max'] * 100, 2);
            $m->total_marks = $m->max_marks;
            $m->grade_label = self::gradeFor($pct, $one['grades']);
            return $m;
        });

        $skill = fn ($name, $type, $grade) => (object) [
            'area'  => (object) ['name' => $name, 'category' => (object) ['type' => $type]],
            'grade' => (object) ['grade' => $grade],
        ];

        $year = $enrollment->academicYear;
        $from = $year && $year->start_date ? Carbon::parse($year->start_date) : Carbon::create(null, 4, 1);

        return [
            'exam'   => $exam,
            'sheets' => collect([[
                'enrollment'     => $enrollment,
                'student'        => $student,
                'result'         => $one['result'],
                'subjectMarks'   => $subjectMarks,
                'grades'         => $one['grades'],
                'total_students' => 30,
                'has_practical'  => true,
                'promotion'      => 'Promoted to Class 6',
                'attendance'     => [
                    'from'       => $from,
                    'to'         => $from->copy()->addMonths(4),
                    'total_days' => 96,
                    'present'    => 90,
                    'percentage' => 93.75,
                ],
                'skillMarks'     => collect([
                    $skill('Sports', 'co_curricular', 'A'),
                    $skill('Art & Craft', 'co_curricular', 'B'),
                    $skill('Discipline', 'behavioral', 'A'),
                    $skill('Punctuality', 'behavioral', 'A'),
                ]),
                'bodyText'       => self::marksheetBody($template->body_text, $student, $enrollment, $exam) ?? '',
                'footerText'     => (string) $template->footer_text,
            ]]),
        ];
    }
}
