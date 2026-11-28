{{-- Classic Report Card = the layout before T346 Round 2 (moved here unchanged from print.blade.php). A full page of its own;
     print.blade.php includes it for design 'classic'. Only data fixes: subject total / grade, overall grade name, sheet total,
     "-" for 0 attendance days, no Print button / auto print in the live preview --}}
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Report Card</title>
    <link rel="icon" href="{{ $schoolBrand->icon_url ?: ($mssIcon ?: asset('backend/assets/images/favicon-32x32.png')) }}" type="{{ $schoolBrand->icon_url ? 'image/webp' : 'image/png' }}" />
    @include('partials.exam_print.watermark_css')
    {{-- shared footer CSS (signature row + footer text), see partials/exam_print/footer --}}
    @include('partials.exam_print.footer_css')
    <style>
        @page { size: A4; margin: 12mm; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 13px; color: #212529; }
        /* T346: footer pinned to the page bottom: min-height (A4 page) + flex column, NO fixed height / overflow, so a long report card flows onto the next page and nothing is clipped */
        /* overflow: clip = a watermark taller than the table can never reach past the sheet and add a page; the sheet still grows with its content, so no text is clipped */
        .sheet { page-break-after: always; position: relative; min-height: 270mm; padding: 10px; box-sizing: border-box; display: flex; flex-direction: column; overflow: clip; }
        .sheet:last-child { page-break-after: auto; }
        /* old: opacity: 0.15 (now the inline opacity from background_opacity, 15 for the old templates) */
        .sheet-bg { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: 0.15; z-index: 0; }
        /* old: .sheet-content { position: relative; z-index: 1; } */
        .sheet-content { position: relative; z-index: 1; flex: 1 1 auto; display: flex; flex-direction: column; }
        .rc-main > :last-child { margin-bottom: 0; } /* the old layout collapsed this margin into the 40px above the signatures; keep the same total height */
        .rc-foot { margin-top: auto; } /* signatures + footer text sit at the bottom of a short page; .rc-main keeps normal block margins */

        .header { text-align: center; margin-bottom: 10px; }
        .header img.header-img { max-height: 60px; margin-bottom: 4px; }
        .school-name { font-size: 22px; font-weight: bold; margin: 0; }
        .school-meta { font-size: 12px; color: #444; margin: 2px 0 0; }

        .student-info-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .student-info-table td { padding: 3px 6px; font-size: 13px; }
        .student-info-table td.label { font-weight: bold; width: 110px; }
        .student-photo { width: 80px; height: 90px; object-fit: cover; border: 1px solid #999; float: right; }

        .body-text { margin: 10px 0; text-align: justify; }

        table.marks-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.marks-table th, table.marks-table td { border: 1px solid #666; padding: 4px 6px; font-size: 12px; text-align: center; }
        table.marks-table th { background: #f0f0f0; }

        .section-title { font-weight: bold; font-size: 14px; margin: 10px 0 4px; border-bottom: 1px solid #999; }

        .summary-row { display: flex; flex-wrap: wrap; gap: 20px; margin-bottom: 8px; }
        .summary-row .box { font-size: 13px; }

        /* T346 R2: align-items flex-end, so a tall signature image cannot push one line lower than the others (no images = same as before) */
        .signatures { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 40px; }
        .signatures div { text-align: center; width: 30%; }
        .signatures img { max-height: 45px; display: block; margin: 0 auto 4px; }
        .signatures .line { border-top: 1px solid #333; margin-top: 30px; padding-top: 4px; font-size: 12px; /* T346 R2: 2 line height for every label (a label can wrap to 2 lines), so the bottom aligned lines stay level */ min-height: calc(2.4em + 5px); }

        .footer-text { text-align: center; font-size: 11px; color: #666; margin-top: 16px; }

        /* Report Card fit levels (cumulative, same idea as Modern / Formal): many subjects + sections ON still fit ONE A4 page, beyond that the sheet flows, nothing is clipped */
        .sheet.rcf1 .header img.header-img { max-height: 48px; }
        .sheet.rcf1 .header { margin-bottom: 6px; }
        .sheet.rcf1 .student-photo { width: 66px; height: 76px; }
        .sheet.rcf1 .section-title { margin: 6px 0 3px; }
        .sheet.rcf1 .body-text { margin: 6px 0; }
        .sheet.rcf1 table.marks-table { margin-bottom: 8px; }
        .sheet.rcf1 .signatures { margin-top: 24px; }
        .sheet.rcf1 .signatures .line { margin-top: 20px; }
        .sheet.rcf2 table.marks-table th, .sheet.rcf2 table.marks-table td { padding: 2px 6px; font-size: 11.5px; }
        .sheet.rcf2 .student-info-table td { padding: 1px 6px; font-size: 12px; }
        .sheet.rcf2 .summary-row { margin-bottom: 4px; gap: 14px; }
        .sheet.rcf2 .footer-text { margin-top: 8px; }
        .sheet.rcf3 table.marks-table th, .sheet.rcf3 table.marks-table td { padding: 1px 5px; font-size: 11px; }
        .sheet.rcf3 .student-photo { width: 54px; height: 62px; }
        .sheet.rcf3 .school-name { font-size: 18px; }
        .sheet.rcf3 .header img.header-img { max-height: 36px; }
        .sheet.rcf3 .section-title { font-size: 12.5px; margin: 4px 0 2px; }
        .sheet.rcf3 .signatures img { max-height: 30px; }
        .sheet.rcf3 .signatures .line { margin-top: 12px; }
        .sheet.rcf4 .student-photo { display: none; }
        .sheet.rcf4 table.marks-table th, .sheet.rcf4 table.marks-table td { padding: 0 4px; font-size: 10.5px; }
        .sheet.rcf4 .student-info-table td, .sheet.rcf4 .summary-row .box, .sheet.rcf4 .body-text { font-size: 11px; margin-top: 0; margin-bottom: 2px; }
        .sheet.rcf4 .header img.header-img { max-height: 28px; }
        .sheet.rcf4 .signatures { margin-top: 12px; }

        @media print {
            .no-print { display: none; }
        }
    </style>
</head>
<body style="{{ $isPreview ? 'background:#fff;margin:0;' : '' }}">

@if(!$isPreview)
<div class="no-print text-end p-2">
    <button onclick="window.print()">Print</button>
</div>
@endif

@foreach($sheets as $sheet)
    @php
        $enrollment = $sheet['enrollment'];
        $student    = $enrollment->student;
        $bgs        = \App\Services\PrintDesignService::background($template); // T346 background / watermark
    @endphp
    {{-- old: <div class="sheet"> (rcf1..rcf4 = fit levels by subjects + sections ON, PrintDesignService::cardFit) --}}
    {{-- old: cardFit($sheet['subjectMarks']->count(), $template) (no $sheet) --}}
    <div class="sheet {{ \App\Services\PrintDesignService::cardFit($sheet['subjectMarks']->count(), $template, $sheet) }}">

        {{-- old: @if($template->background_image) (always a whole-page picture at 15%); now whole page with the saved opacity, or a watermark behind the marks table --}}
        @if($template->background_image && $bgs['position'] === 'full')
            {{-- old: <img class="sheet-bg" src="..."> --}}
            <img class="sheet-bg" src="{{ $template->imageUrl('background_image') }}" data-preview-img="background_image" style="opacity: {{ $bgs['alpha'] }};">
        @endif

        <div class="sheet-content">
        <div class="rc-main">

            {{-- Header: always from Site Settings, never from template --}}
            <div class="header">
                @if($template->header_image)
                    <img class="header-img" src="{{ $template->imageUrl('header_image') }}">
                @elseif($siteSetting?->logo)
                    <img class="header-img" src="{{ asset('uploads/site_setting/' . $siteSetting->logo) }}">
                @endif
                <p class="school-name">{{ $siteSetting->school_name ?? '' }}</p>
                <p class="school-meta">
                    {{ $siteSetting->address ?? '' }}
                    @if($siteSetting?->phone) &nbsp;|&nbsp; {{ $siteSetting->phone }} @endif
                    @if($siteSetting?->email) &nbsp;|&nbsp; {{ $siteSetting->email }} @endif
                </p>
                <h5 class="mt-2 mb-0">Report Card — {{ $exam->name }}</h5>
            </div>

            {{-- Student Info --}}
            <table class="student-info-table">
                <tr>
                    <td colspan="4">
                        @if($template->show_photo && $student?->photo)
                            <img class="student-photo" src="{{ $student->photo_url }}">
                        @endif

                        @if($template->show_name)
                            <div><span class="label" style="font-weight:bold;">Name:</span> {{ $student->full_name ?? '' }}</div>
                        @endif
                        @if($template->show_father_name)
                            <div><span class="label" style="font-weight:bold;">Father Name:</span> {{ optional($student->parent)->father_name ?? '' }}</div>
                        @endif
                        @if($template->show_mother_name)
                            <div><span class="label" style="font-weight:bold;">Mother Name:</span> {{ optional($student->parent)->mother_name ?? '' }}</div>
                        @endif
                        @if($template->show_admission_no)
                            <div><span class="label" style="font-weight:bold;">Admission No:</span> {{ $student->admission_no ?? '' }}</div>
                        @endif
                        @if($template->show_roll_number)
                            <div><span class="label" style="font-weight:bold;">Roll No:</span> {{ $enrollment->roll_no ?? '' }}</div>
                        @endif
                        @if($template->show_class)
                            <div><span class="label" style="font-weight:bold;">Class:</span> {{ $enrollment->schoolClass->name ?? '' }}</div>
                        @endif
                        @if($template->show_section)
                            <div><span class="label" style="font-weight:bold;">Section:</span> {{ $enrollment->section->name ?? '' }}</div>
                        @endif
                        @if($template->show_dob)
                            <div><span class="label" style="font-weight:bold;">Date of Birth:</span> {{ $student->date_of_birth ? \Carbon\Carbon::parse($student->date_of_birth)->format('d M Y') : '' }}</div>
                        @endif
                    </td>
                </tr>
            </table>

            {{-- Body Text (placeholders already replaced in controller) --}}
            @if($sheet['bodyText'])
                <p class="body-text">{{ $sheet['bodyText'] }}</p>
            @endif

            {{-- Marks & Grade — current exam only --}}
            <div class="section-title">Academic Performance</div>
            {{-- T346: watermark behind the marks table (Background Position = "Behind marks table") --}}
            @if($bgs['table'])<div class="ep-wm-box"><img class="ep-wm" src="{{ $bgs['url'] }}" data-preview-img="background_image" style="width: {{ $bgs['size'] }}%; opacity: {{ $bgs['alpha'] }};" alt="">@endif
            {{-- T357 R2: a class with a practical part prints the wide Theory / Practical table (shared partial); other classes keep the table below exactly as before --}}
            @if(!empty($sheet['has_practical']))
            @include('partials.exam_print.practical_table', ['subjects' => $sheet['subjectMarks'], 'result' => $sheet['result'], 'grades' => $sheet['grades'], 'tableClass' => 'marks-table', 'leftClass' => '', 'details' => false, 'showGrade' => true, 'remark' => false])
            @else
            <table class="marks-table">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>Marks Obtained</th>
                        <th>Total Marks</th>
                        <th>Grade</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sheet['subjectMarks'] as $mark)
                        <tr>
                            <td>{{ $mark->subject->name ?? '' }}</td>
                            <td>{{ $mark->marks_obtained ?? '-' }}</td>
                            <td>{{ $mark->total_marks ?? '-' }}</td>{{-- now set from exam_schedules.max_marks in the controller --}}
                            {{-- old: {{ $mark->grade->grade ?? '-' }} (mark_sheets has no grade, always "-") --}}
                            <td>{{ $mark->grade_label ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No subject marks found.</td></tr>
                    @endforelse
                </tbody>
                @if($sheet['result'])
                    <tfoot>
                        <tr>
                            <th>Overall</th>
                            <th>{{ $sheet['result']->obtained_marks ?? '-' }}</th>
                            {{-- old: {{ $sheet['result']->total_marks ?? '-' }} / {{ $sheet['result']->grade->grade ?? '-' }} (column is grade_name) --}}
                            <th>{{ \App\Services\PrintDesignService::sheetTotal($sheet['subjectMarks'], $sheet['result']) ?? '-' }}</th>
                            <th>{{ $sheet['result']->grade->grade_name ?? '-' }}</th>
                        </tr>
                    </tfoot>
                @endif
            </table>
            @endif
            @if($bgs['table'])</div>@endif

            {{-- Attendance Summary — cumulative session-start to this exam --}}
            @if($template->show_attendance_summary)
                <div class="section-title">Attendance Summary</div>
                <div class="summary-row">
                    <div class="box"><strong>Period:</strong> {{ $sheet['attendance']['from']->format('d M Y') }} — {{ $sheet['attendance']['to']->format('d M Y') }}</div>
                    <div class="box"><strong>Total Days:</strong> {{ $sheet['attendance']['total_days'] }}</div>
                    <div class="box"><strong>Present:</strong> {{ $sheet['attendance']['present'] }}</div>
                    {{-- old: {{ $sheet['attendance']['percentage'] }}% (0 marked days printed "0%") --}}
                    <div class="box"><strong>Percentage:</strong> {{ $sheet['attendance']['percentage'] !== null ? $sheet['attendance']['percentage'] . '%' : '-' }}</div>
                </div>
            @endif

            {{-- Co-Curricular --}}
            @if($template->show_co_curricular)
                @php $coCurricular = $sheet['skillMarks']->filter(fn($s) => optional($s->area->category)->type === 'co_curricular'); @endphp
                @if($coCurricular->count())
                    <div class="section-title">Co-Curricular</div>
                    <table class="marks-table">
                        <thead><tr><th>Area</th><th>Grade</th></tr></thead>
                        <tbody>
                            @foreach($coCurricular as $skill)
                                <tr><td>{{ $skill->area->name ?? '' }}</td><td>{{ $skill->grade->grade ?? '-' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            @endif

            {{-- Behavioral --}}
            @if($template->show_behavioral)
                @php $behavioral = $sheet['skillMarks']->filter(fn($s) => optional($s->area->category)->type === 'behavioral'); @endphp
                @if($behavioral->count())
                    <div class="section-title">Behavioral Assessment</div>
                    <table class="marks-table">
                        <thead><tr><th>Area</th><th>Grade</th></tr></thead>
                        <tbody>
                            @foreach($behavioral as $skill)
                                <tr><td>{{ $skill->area->name ?? '' }}</td><td>{{ $skill->grade->grade ?? '-' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            @endif

            {{-- Class Teacher Remark --}}
            @if($template->show_class_teacher_remark)
                <div class="section-title">Class Teacher's Remark</div>
                <p>{{ $sheet['classTeacherRemark'] ?? '_______________________________________________' }}</p>
            @endif

            </div>{{-- /.rc-main --}}

            <div class="rc-foot">
            {{-- old (Signatures: Class Teacher | Principal + middle_sign | Parent / Guardian + right_sign, no stamp; then footer text + Printed on):
            <div class="signatures">
                <div>
                    @if($template->left_sign)
                        <img src="{{ $template->imageUrl('left_sign') }}">
                    @endif
                    <div class="line">Class Teacher</div>
                </div>
                <div>
                    @if($template->middle_sign)
                        <img src="{{ $template->imageUrl('middle_sign') }}">
                    @endif
                    <div class="line">Principal</div>
                </div>
                <div>
                    @if($template->right_sign)
                        <img src="{{ $template->imageUrl('right_sign') }}">
                    @endif
                    <div class="line">Parent / Guardian</div>
                </div>
            </div>
            @if($sheet['footerText'])
                <p class="footer-text">{{ $sheet['footerText'] }}</p>
            @endif
            @if($template->show_printing_date)
                <p class="footer-text">Printed on: {{ now()->format('d-m-Y') }}</p>
            @endif --}}
            {{-- Shared footer (same as Modern / Formal and the marksheet): Class Teacher | Examiner + stamp | Principal (+ Parent / Guardian switch), footer text, Printed on --}}
            <div style="display: flex; flex-direction: column; gap: 2mm; margin-top: 40px;">
                @include('partials.exam_print.footer', ['labels' => ['left' => 'Class Teacher', 'middle' => 'Examiner', 'right' => 'Principal'], 'footerText' => $sheet['footerText'], 'showDate' => (bool) $template->show_printing_date])
            </div>
            </div>{{-- /.rc-foot --}}

        </div>
    </div>
@endforeach

@if(!$isPreview)
<script>
    window.onload = function() {
        window.print();
    };
</script>
@endif

</body>
</html>