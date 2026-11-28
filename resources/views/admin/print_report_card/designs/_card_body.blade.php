{{-- Shared middle part of one Report Card for the Modern and Formal designs (T346 Round 2): student block, body text, marks table
     (grade + Pass/Fail per subject when show_subject_details), summary, grade scale, attendance, promotion, co-curricular, conduct, remarks.
     Needs $template, $exam, $enrollment, $student, $result, $subjects, $sheet. Landscape: marks on the left, the rest on the right --}}
@once
<style>
    .rc-cols { display: flex; flex-direction: column; gap: 3mm; flex: 1; min-height: 0; }
    .rc-col { display: flex; flex-direction: column; gap: 3mm; min-width: 0; }
    .ep-page.landscape .rc-cols { display: grid; grid-template-columns: 1.25fr 1fr; gap: 0 5mm; align-items: start; }
    .rc-row { display: grid; grid-template-columns: 1fr 1fr; gap: 3mm; }
    .rc-box { border: .25mm solid #444; padding: 1.2mm 2mm; font-size: 9.5pt; }
    .rc-box .rc-k { display: block; font-size: 7.5pt; text-transform: uppercase; letter-spacing: .5pt; color: #555; font-weight: bold; margin-bottom: .5mm; }
    .rc-box .rc-v { font-weight: bold; }
    .rc-att { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1mm 2mm; }
    table.rc-skill { width: 100%; border-collapse: collapse; }
    table.rc-skill th, table.rc-skill td { border: .25mm solid #888; padding: .6mm 1.5mm; font-size: 8.5pt; text-align: left; }
    table.rc-skill th { background: rgba(0, 0, 0, .06); }
    table.rc-skill td.g { text-align: center; width: 14mm; font-weight: bold; }
    .rc-remark { font-size: 9.5pt; }
    .rc-remark .rc-line { display: block; border-bottom: .25mm dotted #555; min-height: 5.5mm; }
    .ep-page.lv1 .rc-box, .ep-page.lv1 .rc-remark { font-size: 8.5pt; }
    .ep-page.lv2 .rc-box, .ep-page.lv2 .rc-remark, .ep-page.lv2 table.rc-skill td, .ep-page.lv2 table.rc-skill th { font-size: 7.5pt; }
    .ep-page.lv2 .rc-remark .rc-line { min-height: 4mm; }
    .ep-page.landscape .rc-box { padding: .8mm 1.5mm; font-size: 8.5pt; }
    .ep-page.landscape table.rc-skill th, .ep-page.landscape table.rc-skill td { font-size: 7.5pt; padding: .3mm 1.2mm; }
    .ep-page.landscape .rc-remark { font-size: 8.5pt; }
    .ep-page.landscape .rc-remark .rc-line { min-height: 4.5mm; }
    .ep-page.landscape .rc-col, .ep-page.landscape .rc-row { gap: 2mm; }
    /* flow (Report Card Modern / Formal): old = fixed one-page box with overflow hidden (a long card was cut). Now min-height = A4 page, height grows with the content,
       the footer stays at the bottom of a short card and a long card continues on the next page */
    .ep-page.flow.portrait { height: auto; min-height: 276mm; overflow: visible; }
    .ep-page.flow.landscape { height: auto; min-height: 189mm; overflow: visible; }
    .ep-page.flow.modern .mo-main, .ep-page.flow.formal .fo-main, .ep-page.flow.formal .fo-frame { flex: 1 0 auto; overflow: visible; }

    /* Report Card fit levels (PrintDesignService::cardFit): cumulative rcf1 .. rcf4 by subjects + sections ON, so a full card stays on ONE page.
       Landscape already has its own compact rules (base.blade.php), so these are portrait; landscape only gets the rcf3 / rcf4 extras at the end */
    .ep-page.rcf1.portrait .ep-photo { width: 20mm; height: 24mm; }
    .ep-page.rcf1.portrait .ep-logo { max-height: 22mm; }
    .ep-page.rcf1.portrait .ep-sign-img { max-height: 11mm; }
    .ep-page.rcf1.portrait .ep-stamp { max-height: 16mm; max-width: 16mm; }
    .ep-page.rcf1.portrait .rc-cols, .ep-page.rcf1.portrait .rc-col, .ep-page.rcf1.portrait .rc-row, .ep-page.rcf1.portrait .ep-lower { gap: 2mm; }
    .ep-page.rcf1.portrait .mo-main, .ep-page.rcf1.portrait .fo-main { gap: 2.5mm; }
    /* T346: rows get tighter padding first (text stays 10.5pt) */
    .ep-page.rcf1.portrait table.ep-table th, .ep-page.rcf1.portrait table.ep-table td { padding: .7mm 2mm; }

    /* old: .ep-page.rcf2.portrait .ep-field { font-size: 9.5pt; } (field text now shrinks only from rcf3) */
    .ep-page.rcf2.portrait .ep-info-grid { gap: .6mm 6mm; }
    .ep-page.rcf2.portrait .ep-body-text { font-size: 9.5pt; line-height: 1.3; }
    /* old: padding .5mm 1.5mm; font-size: 9pt (now padding only, text stays 10.5pt) */
    .ep-page.rcf2.portrait table.ep-table th, .ep-page.rcf2.portrait table.ep-table td { padding: .5mm 1.5mm; }
    .ep-page.rcf2.portrait .rc-box { padding: .8mm 2mm; }
    .ep-page.rcf2.portrait .rc-remark .rc-line { min-height: 4mm; }
    .ep-page.rcf2.portrait .mo-main, .ep-page.rcf2.portrait .fo-main { gap: 2mm; }

    .ep-page.rcf3.portrait .ep-photo { width: 18mm; height: 22mm; }
    .ep-page.rcf3.portrait .ep-logo { max-height: 16mm; }
    .ep-page.rcf3.portrait .ep-sign-img { max-height: 9mm; }
    .ep-page.rcf3.portrait .ep-stamp { max-height: 14mm; max-width: 14mm; }
    .ep-page.rcf3.portrait .ep-field { font-size: 8.5pt; }
    .ep-page.rcf3.portrait table.ep-table th, .ep-page.rcf3.portrait table.ep-table td { padding: .4mm 1.2mm; font-size: 8.75pt; }
    .ep-page.rcf3.portrait .rc-remark .rc-line { min-height: 3.5mm; }
    .ep-page.rcf3.portrait .ep-footer-text { font-size: 7.5pt; }
    .ep-page.rcf3.portrait .ep-summary > div { padding: .8mm 2mm; }
    .ep-page.rcf3.portrait .ep-sign-line { font-size: 9pt; }
    .ep-page.rcf3.modern.portrait .mo-band { padding: 3mm 10mm 2.5mm; }
    .ep-page.rcf3.modern.portrait .mo-foot { padding: 1mm 10mm 2mm; gap: 1mm; }
    .ep-page.rcf3.formal.portrait .fo-head { padding-bottom: 1.5mm; }
    .ep-page.rcf3.portrait .rc-cols, .ep-page.rcf3.portrait .rc-col, .ep-page.rcf3.portrait .rc-row, .ep-page.rcf3.portrait .ep-lower { gap: 1.5mm; }

    .ep-page.rcf4.portrait .ep-photo { display: none; }
    .ep-page.rcf4.portrait .ep-field, .ep-page.rcf4.portrait .ep-body-text { font-size: 8pt; }
    .ep-page.rcf4.portrait table.ep-table th, .ep-page.rcf4.portrait table.ep-table td { padding: 0 1mm; font-size: 8pt; }
    .ep-page.rcf4.portrait .rc-box, .ep-page.rcf4.portrait table.rc-skill th, .ep-page.rcf4.portrait table.rc-skill td, .ep-page.rcf4.portrait .rc-remark { font-size: 7.5pt; }
    .ep-page.rcf4.portrait .ep-logo { max-height: 12mm; }
    .ep-page.rcf4.portrait .ep-stamp { max-height: 10mm; max-width: 10mm; }
    .ep-page.rcf4.portrait .ep-sign-img { max-height: 7mm; }
    .ep-page.rcf4.portrait .ep-school { font-size: 16pt; }

    .ep-page.rcf1.landscape .rc-remark .rc-line { min-height: 4mm; }
    .ep-page.rcf1.landscape .mo-main, .ep-page.rcf1.landscape .fo-main { gap: 1.5mm; }
    .ep-page.rcf2.landscape .rc-box { padding: .5mm 1.5mm; }
    .ep-page.rcf2.landscape .ep-body-text { font-size: 8.5pt; line-height: 1.2; }
    .ep-page.rcf2.landscape .rc-remark .rc-line { min-height: 3.5mm; }
    .ep-page.rcf2.landscape .ep-summary > div { padding: .5mm 1.5mm; }
    .ep-page.rcf3.landscape .ep-field { font-size: 8pt; }
    .ep-page.rcf3.landscape table.ep-table th, .ep-page.rcf3.landscape table.ep-table td { padding: .1mm 1mm; font-size: 7.5pt; }
    .ep-page.rcf4.landscape .ep-photo { display: none; }
    .ep-page.rcf4.landscape .ep-field, .ep-page.rcf4.landscape .ep-body-text { font-size: 7.5pt; }
    .ep-page.rcf4.landscape table.ep-table th, .ep-page.rcf4.landscape table.ep-table td { padding: 0 1mm; font-size: 7pt; }
    .ep-page.rcf4.landscape .rc-box, .ep-page.rcf4.landscape table.rc-skill th, .ep-page.rcf4.landscape table.rc-skill td, .ep-page.rcf4.landscape .rc-remark { font-size: 7pt; }
    .ep-page.rcf4.landscape .ep-logo { max-height: 10mm; }
    .ep-page.rcf4.landscape .ep-stamp { max-height: 8mm; max-width: 8mm; }
    .ep-page.rcf4.landscape .ep-sign-img { max-height: 6mm; }
    .ep-page.rcf4.landscape .ep-school { font-size: 13pt; }
</style>
@endonce
@php
    $fields = [];
    if ($template->show_name) { $fields[] = ['Name', $student->full_name ?? '-']; }
    if ($template->show_father_name) { $fields[] = ['Father Name', optional($student->parent)->father_name ?: '-']; }
    if ($template->show_mother_name) { $fields[] = ['Mother Name', optional($student->parent)->mother_name ?: '-']; }
    if ($template->show_admission_no) { $fields[] = ['Admission No', $student->admission_no ?? '-']; }
    if ($template->show_roll_number) { $fields[] = ['Roll Number', $enrollment->roll_no ?? '-']; }
    if ($template->show_class) { $fields[] = ['Class', $enrollment->schoolClass->name ?? '-']; }
    if ($template->show_section) { $fields[] = ['Section', $enrollment->section->name ?? '-']; }
    if ($template->show_dob) { $fields[] = ['Date Of Birth', $student->date_of_birth ? \Carbon\Carbon::parse($student->date_of_birth)->format('d-m-Y') : '-']; }
    $fields[] = ['Session', $exam->academicYear->name ?? '-'];

    $grades = $sheet['grades'] ?? collect();
    $details = $template->show_subject_details;
    $colCount = 4 + ($details ? 3 : 0);
    $sheetTotal = \App\Services\PrintDesignService::sheetTotal($subjects, $result);
    $wordsText = ($result->obtained_marks ?? null) ? strtoupper(\App\Services\PrintDesignService::numberToWords($result->obtained_marks)) : '-';
    $positionText = \App\Services\PrintDesignService::positionText($result, $sheet['total_students'] ?? null);
    $att = $sheet['attendance'] ?? null;
    $skills = $sheet['skillMarks'] ?? collect();
    $coCurricular = $template->show_co_curricular ? $skills->filter(fn ($s) => optional($s->area->category)->type === 'co_curricular') : collect();
    $behavioral = $template->show_behavioral ? $skills->filter(fn ($s) => optional($s->area->category)->type === 'behavioral') : collect();
@endphp

@if(count($fields) || $template->show_photo)
<div class="ep-info">
    <div class="ep-info-grid">
        @foreach($fields as $f)
        <div class="ep-field"><span class="lbl">{{ $f[0] }}:</span><span class="val">{{ $f[1] }}</span></div>
        @endforeach
    </div>
    @if($template->show_photo)
    <img class="ep-photo" src="{{ $student->photo_url }}" alt="">
    @endif
</div>
@endif

@if($sheet['bodyText'])
<div class="ep-body-text">{{ $sheet['bodyText'] }}</div>
@endif

<div class="rc-cols">
    <div class="rc-col">
        {{-- T346: watermark behind the marks table (Background Position = "Behind marks table") --}}
        @php $bgs = $bgs ?? \App\Services\PrintDesignService::background($template); @endphp
        @if($bgs['table'])<div class="ep-wm-box"><img class="ep-wm" src="{{ $bgs['url'] }}" data-preview-img="background_image" style="width: {{ $bgs['size'] }}%; opacity: {{ $bgs['alpha'] }};" alt="">@endif
        {{-- T357 R2: a class with a practical part prints the wide Theory / Practical table (shared partial); other classes keep the table below exactly as before --}}
        @if(!empty($sheet['has_practical']))
        @include('partials.exam_print.practical_table', ['tableClass' => 'ep-table', 'leftClass' => 'l', 'details' => $details, 'remark' => false])
        @else
        <table class="ep-table">
            <thead>
                <tr>
                    <th class="l">Subject</th>
                    <th>Total</th>
                    <th>Pass</th>
                    <th>Obtained</th>
                    @if($details)
                    <th>%</th>
                    <th>Grade</th>
                    <th>Pass/Fail</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse($subjects as $mark)
                @php
                    $max = is_numeric($mark->max_marks ?? null) ? (float) $mark->max_marks : null;
                    $pass = is_numeric($mark->passing_marks ?? null) ? (float) $mark->passing_marks : null;
                    $got = is_numeric($mark->marks_obtained ?? null) ? (float) $mark->marks_obtained : null;
                    $pct = ($max && $got !== null) ? round($got / $max * 100, 2) : null;
                    $failed = ($pass !== null && $got !== null) ? $got < $pass : null;
                @endphp
                <tr>
                    <td class="l">{{ $mark->subject->name ?? '-' }}</td>
                    <td>{{ $mark->max_marks ?? '-' }}</td>
                    <td>{{ $mark->passing_marks ?? '-' }}</td>
                    <td>{{ $mark->marks_obtained ?? '-' }}</td>
                    @if($details)
                    <td>{{ $pct !== null ? $pct . '%' : '-' }}</td>
                    <td>{{ $mark->grade_label ?? '-' }}</td>
                    <td class="{{ $failed ? 'ep-fail' : '' }}">{{ $failed === null ? '-' : ($failed ? 'Fail' : 'Pass') }}</td>
                    @endif
                </tr>
                @empty
                <tr>
                    <td colspan="{{ $colCount }}">No marks recorded.</td>
                </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td class="l">Total</td>
                    <td>{{ $sheetTotal ?? '-' }}</td>
                    <td>-</td>
                    <td>{{ $result->obtained_marks ?? '-' }}</td>
                    @if($details)
                    <td>{{ isset($result->percentage) ? $result->percentage . '%' : '-' }}</td>
                    <td>{{ $result->grade->grade_name ?? '-' }}</td>
                    <td>-</td>
                    @endif
                </tr>
            </tfoot>
        </table>
        @endif
        @if($bgs['table'])</div>@endif

        <div class="ep-lower">
            @if($template->show_summary_boxes)
            <div class="ep-words"><strong>Marks in words:</strong> {{ $wordsText }}</div>
            <div class="ep-summary boxes">
                <div><span class="k">Percentage</span><span class="v">{{ isset($result->percentage) ? $result->percentage . '%' : '-' }}</span></div>
                <div><span class="k">Grade</span><span class="v">{{ $result->grade->grade_name ?? '-' }}</span></div>
                {{-- old: $result->status (T355: "Promoted (1 Subject)" label) --}}
                <div><span class="k">Result</span><span class="v">{{ $result->status_label ?? $result->status ?? '-' }}</span></div>
                {{-- old: <span class="v"> (a value like "1 / 6" could wrap onto 2 lines) --}}
                <div><span class="k">Position</span><span class="v" style="white-space: nowrap;">{{ $positionText }}</span></div>
            </div>
            @else
            <div class="ep-summary">
                <div><span class="k">Marks In Words</span><span class="v">{{ $wordsText }}</span></div>
                <div><span class="k">Percentage</span><span class="v">{{ isset($result->percentage) ? $result->percentage . '%' : '-' }}</span></div>
                <div><span class="k">Result</span><span class="v">{{ $result->status_label ?? $result->status ?? '-' }}</span></div>
                <div><span class="k">Position</span><span class="v" style="white-space: nowrap;">{{ $positionText }}</span></div>
            </div>
            @endif

            @if($template->show_grade_scale && $grades->count())
            <table class="ep-grades">
                <tr>
                    <th class="l">Grade</th>
                    @foreach($grades as $g)
                    <td>{{ $g->grade_name }}</td>
                    @endforeach
                </tr>
                <tr>
                    <th class="l">Marks %</th>
                    @foreach($grades as $g)
                    <td>{{ (float) $g->min_percentage }}-{{ (float) $g->max_percentage }}</td>
                    @endforeach
                </tr>
            </table>
            @endif
        </div>
    </div>

    <div class="rc-col">
        @if(($template->show_attendance_summary && $att) || ($template->show_promotion_status && $sheet['promotion']))
        <div class="rc-row" style="{{ ($template->show_attendance_summary && $att && $template->show_promotion_status && $sheet['promotion']) ? 'grid-template-columns: 2fr 1fr;' : 'grid-template-columns: 1fr;' }}">
            @if($template->show_attendance_summary && $att)
            <div class="rc-box">
                <span class="rc-k">Attendance ({{ $att['from']->format('d-m-Y') }} to {{ $att['to']->format('d-m-Y') }})</span>
                <div class="rc-att">
                    <div>Days: <span class="rc-v">{{ $att['total_days'] }}</span></div>
                    <div>Present: <span class="rc-v">{{ $att['present'] }}</span></div>
                    <div>%: <span class="rc-v">{{ $att['percentage'] !== null ? $att['percentage'] . '%' : '-' }}</span></div>
                </div>
            </div>
            @endif
            @if($template->show_promotion_status && $sheet['promotion'])
            <div class="rc-box">
                <span class="rc-k">Promotion Status</span>
                <span class="rc-v">{{ $sheet['promotion'] }}</span>
            </div>
            @endif
        </div>
        @endif

        @if($coCurricular->count() || $behavioral->count())
        <div class="rc-row" style="{{ ($coCurricular->count() && $behavioral->count()) ? '' : 'grid-template-columns: 1fr;' }}">
            @if($coCurricular->count())
            <table class="rc-skill">
                <thead><tr><th>Co-Curricular</th><th class="g">Grade</th></tr></thead>
                <tbody>
                    @foreach($coCurricular as $skill)
                    <tr><td>{{ $skill->area->name ?? '' }}</td><td class="g">{{ $skill->grade->grade ?? '-' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            @endif
            @if($behavioral->count())
            <table class="rc-skill">
                <thead><tr><th>Conduct / Behaviour</th><th class="g">Grade</th></tr></thead>
                <tbody>
                    @foreach($behavioral as $skill)
                    <tr><td>{{ $skill->area->name ?? '' }}</td><td class="g">{{ $skill->grade->grade ?? '-' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            @endif
        </div>
        @endif

        @if($template->show_class_teacher_remark)
        <div class="rc-remark"><strong>Class Teacher's Remark:</strong> <span class="rc-line">{{ $sheet['classTeacherRemark'] ?? '' }}</span></div>
        @endif
        @if($template->show_principal_remark)
        <div class="rc-remark"><strong>Principal's Remark:</strong> <span class="rc-line"></span></div>
        @endif
    </div>
</div>
