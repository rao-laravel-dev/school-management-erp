{{-- Classic marksheet = the original layout, unchanged. Only additions: optional school logo, head signature + name, school stamp (all off for old templates) --}}
@php $bgs = \App\Services\PrintDesignService::background($template); @endphp {{-- T346 background / watermark --}}
@include('partials.exam_print.watermark_css')
<style>
    .marksheet {
        position: relative;
        width: 100%;
        /* T346 R2: the sheet is never wider than the printable page (A4 minus the 10mm margin). On screen it used to be as wide as the browser window,
           so the school-name fit script measured a wider box than the print layout has and the name was cut off when printed. Print width is unchanged */
        max-width: {{ $orientation === 'landscape' ? '277mm' : '190mm' }};
        margin: 0 auto;
        /* old: min-height: {{ $orientation === 'landscape' ? '189mm' : '277mm' }}; (footer followed the table, so it moved with the subject count)
           Now a fixed A4 page box (1mm less than the full height so no blank 2nd page) + flex column; the signature/footer block is pushed down with margin-top:auto, same as Modern */
        height: {{ $orientation === 'landscape' ? '188mm' : '276mm' }};
        display: flex;
        flex-direction: column;
        overflow: hidden;
        padding: 10mm;
        page-break-after: always;
        {{-- old: @if($template->background_image && !str_starts_with((string) $template->imageUrl('background_image'), 'data:')) (now only the whole-page 100% case; the others use an <img> layer / watermark) --}}
        @if($bgs['legacy']) background-image: url('{{ $template->imageUrl('background_image') }}');
        background-size: cover;
        background-position: center;
        @endif
    }

    .marksheet:last-child {
        page-break-after: auto;
    }

    .header-image {
        width: 100%;
        max-height: 200px;
        object-fit: contain;
        margin-bottom: 8px;
    }

    .top-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 6px;
    }

    .top-row img {
        max-height: 70px;
        max-width: 90px;
        object-fit: contain;
    }

    /* "School logo" switch on: bigger logo (24mm tall, 18mm landscape), both sides same width so the school name stays centred. Not used when the switch is off */
    /* old: side-spacer 40mm, logo max 40mm x 24mm (18mm landscape). Now 30mm tall (22mm landscape), width max 45mm (60mm landscape) */
    .top-row.has-logo .side-spacer { width: {{ $orientation === 'landscape' ? '60mm' : '45mm' }} !important; }
    .top-row.has-logo > img.site-logo,
    .top-row.has-logo > img:last-child {
        max-width: {{ $orientation === 'landscape' ? '60mm' : '45mm' }};
        max-height: {{ $orientation === 'landscape' ? '22mm' : '30mm' }};
        flex: none;
        /* equal fixed slots left/right (logo fitted inside, spacer on the empty side) so the name block is centred on the page */
        width: {{ $orientation === 'landscape' ? '60mm' : '45mm' }};
        height: {{ $orientation === 'landscape' ? '22mm' : '30mm' }};
        object-fit: contain;
    }

    /* logo ON only: school name on ONE line (middle box takes the free width, print script shrinks the font, min 12pt). Logo OFF keeps the old wrapping */
    .top-row.has-logo > div:not(.side-spacer) { flex: 1; min-width: 0; }
    .top-row.has-logo .school-name { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    .school-name {
        text-align: center;
        font-size: 40px;
        font-weight: bold;
        margin: 0;
    }

    .exam-name {
        text-align: center;
        font-size: 22px;
        margin: 2px 0 0;
    }

    .exam-center {
        text-align: center;
        font-size: 16px;
        color: #555;
        margin: 2px 0 0;
    }

    .school-contact {
        text-align: center;
        font-size: 11px;
        color: #555;
        margin: 2px 0 0;
    }

    .student-info {
        display: flex;
        justify-content: space-between;
        margin-bottom: 10px;
    }

    .student-info table td {
        padding: 2px 6px 2px 0;
        vertical-align: top;
    }

    .student-photo {
        width: 90px;
        height: 100px;
        object-fit: cover;
        border: 1px solid #999;
    }

    .body-text {
        margin-bottom: 10px;
        line-height: 1.5;
    }

    table.marks-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
    }

    table.marks-table th,
    table.marks-table td {
        border: 1px solid #333;
        padding: 5px 8px;
        text-align: center;
        font-size: 12.5px;
    }

    table.marks-table th {
        background: #f0f0f0;
    }

    table.marks-table tfoot td {
        background: #f0f0f0;
    }

    table.summary-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 14px;
        font-size: 12.5px;
    }

    table.summary-table td {
        border: 1px solid #333;
        padding: 5px 8px;
    }

    table.summary-table td.label-cell {
        background: #f0f0f0;
        font-weight: bold;
        white-space: nowrap;
        width: 1%;
    }

    table.summary-table td.value-cell {
        text-align: center;
    }

    /* T346: Position "1 / 6" stays on one line */
    table.summary-table td.value-cell.nowrap {
        white-space: nowrap;
    }

    table.summary-table td.full-row {
        text-align: left;
    }

    .sign-row {
        display: flex;
        justify-content: space-between;
        /* T346 R2: bottom aligned, so a tall stamp / signature image cannot push one label line lower than the others (no images = same as before) */
        align-items: flex-end;
        /* old: margin-top: 40px; (auto = pinned to the bottom of the page box) */
        margin-top: auto;
        padding-top: 40px;
        flex: none;
    }

    .sign-block {
        text-align: center;
        width: 30%;
    }

    .sign-block img {
        max-height: 45px;
        object-fit: contain;
    }

    .sign-block img.stamp-img {
        max-height: 70px;
    }

    .sign-line {
        border-top: 1px solid #333;
        margin-top: 30px;
        padding-top: 4px;
        font-size: 12px;
    }

    /* Head signature ON: the Principal label has 2 lines (name + title); all three labels get the same 2 line height so the three lines stay level */
    .sign-row.two-line .sign-line {
        min-height: calc(2.4em + 5px);
    }

    .footer-text {
        text-align: center;
        font-size: 11px;
        color: #555;
        margin-top: 20px;
    }

    /* T346 R2: Classic fits ONE page. Landscape has only ~169mm of height (portrait ~257mm), so it gets a compact layout; many subjects get tighter rows.
       Portrait with up to 10 subjects is unchanged (none of these rules apply) */
    .marksheet.landscape .school-name { font-size: 28px; }
    .marksheet.landscape .exam-name { font-size: 18px; }
    .marksheet.landscape .exam-center { font-size: 14px; }
    .marksheet.landscape .student-info { margin-bottom: 6px; }
    .marksheet.landscape .student-info table { display: block; flex: 1; }
    .marksheet.landscape .student-info table tbody { display: grid; grid-template-columns: repeat(3, auto); column-gap: 8mm; justify-content: start; }
    .marksheet.landscape .student-info table tr { display: flex; }
    .marksheet.landscape .student-photo { width: 70px; height: 80px; }
    .marksheet.landscape .body-text { margin-bottom: 6px; line-height: 1.3; }
    .marksheet.landscape table.marks-table { margin-bottom: 6px; }
    .marksheet.landscape table.marks-table th,
    .marksheet.landscape table.marks-table td { padding: 3px 8px; }
    .marksheet.landscape table.summary-table { margin-bottom: 6px; }
    .marksheet.landscape table.summary-table td { padding: 3px 8px; }
    /* old: .marksheet.landscape .sign-row { margin-top: 14px; } */
    .marksheet.landscape .sign-row { padding-top: 14px; }
    .marksheet.landscape .sign-block img { max-height: 34px; }
    .marksheet.landscape .sign-block img.stamp-img { max-height: 45px; }
    .marksheet.landscape .sign-line { margin-top: 8px; }
    .marksheet.landscape .footer-text { margin-top: 6px; }

    .marksheet.lv1 table.marks-table th, .marksheet.lv1 table.marks-table td { padding: 3px 6px; font-size: 11.5px; }
    .marksheet.lv2 table.marks-table th, .marksheet.lv2 table.marks-table td { padding: 1px 4px; font-size: 10.5px; }
    /* lv3 = landscape with more than 12 subjects: smallest text, no photo */
    .marksheet.lv3 table.marks-table th, .marksheet.lv3 table.marks-table td { padding: 0 4px; font-size: 9.5px; }
    .marksheet.lv3 table.summary-table td { padding: 1px 6px; font-size: 11px; }
    .marksheet.lv3 .student-photo { display: none; }
    .marksheet.lv3 .student-info table td { font-size: 11px; padding: 1px 6px 1px 0; }
    .marksheet.lv3 .body-text { font-size: 11px; margin-bottom: 4px; }
</style>

{{-- Live preview only: same A4 page box (printable area) as Modern / Formal so the preview scales the same way. Print output is untouched. --}}
@if($isPreview)
<style>
    body.ep-preview { background: #eee; padding: 10px; }
    .cl-preview-page { width: {{ $orientation === 'landscape' ? '277mm' : '190mm' }}; height: {{ $orientation === 'landscape' ? '189mm' : '276mm' }}; margin: 0 auto; overflow: hidden; background: #fff; box-shadow: 0 2px 10px rgba(0, 0, 0, .25); }
</style>
<div class="cl-preview-page">
@endif
@foreach($sheets as $sheet)
@php
    $enrollment = $sheet['enrollment'];
    $student = $sheet['student'];
    $result = $sheet['result'];
    $subjects = $sheet['subjects'];
@endphp
{{-- old: <div class="marksheet"> --}}
{{-- extras = true: tighter subject limits (Classic carries more content than Modern / Formal) --}}
<div class="marksheet {{ $orientation }} {{ \App\Services\PrintDesignService::fitLevel(count($subjects), $orientation, true) }} {{ $bgs['layer'] ? 'has-bg-layer' : '' }}">
    {{-- T346: whole-page picture with opacity (or a picture picked in the live preview); 100% saved picture stays the CSS background above --}}
    @if($bgs['layer'])
    <img class="ep-bg-full" src="{{ $bgs['url'] }}" data-preview-img="background_image" style="opacity: {{ $bgs['alpha'] }};" alt="">
    @endif

    @if($template->header_image)
    <img src="{{ $template->imageUrl('header_image') }}" data-preview-img="header_image" class="header-image">
    @endif

    <div class="top-row {{ $branding['logo_url'] ? 'has-logo' : '' }}">
        {{-- old: school logo block was commented out here (side logo). Now only shown when the template switch "School logo" is on --}}
        @if($branding['logo_url'])
        <img src="{{ $branding['logo_url'] }}" class="site-logo">
        @else
        <div style="width:90px;" class="side-spacer"></div>
        @endif

        <div>
            <p class="school-name">{{ $siteSetting->school_name }}</p>
            <p class="exam-name">{{ $template->exam_name ?? $exam->name }}</p>
            @if($template->exam_center)
            <p class="exam-center">{{ $template->exam_center }}</p>
            @endif
            @if($siteSetting->address || $siteSetting->phone || $siteSetting->email)
            <p class="school-contact">
                {{ $siteSetting->address }}
                @if($siteSetting->phone) | Ph: {{ $siteSetting->phone }} @endif
                @if($siteSetting->email) | {{ $siteSetting->email }} @endif
            </p>
            @endif
        </div>

        @if($template->right_logo)
        <img src="{{ $template->imageUrl('right_logo') }}" data-preview-img="right_logo">
        @else
        <div style="width:90px;" class="side-spacer"></div>
        @endif
    </div>

    <div class="student-info">
        <table>
            @if($template->show_name)
            <tr>
                <td><strong>Name:</strong></td>
                <td>{{ $student->full_name ?? '-' }}</td>
            </tr>
            @endif
            @if($template->show_father_name)
            <tr>
                <td><strong>Father Name:</strong></td>
                <td>{{ $student->parent->father_name ?? '-' }}</td>
            </tr>
            @endif
            @if($template->show_mother_name)
            <tr>
                <td><strong>Mother Name:</strong></td>
                {{-- old: {{ $student->mother_name ?? '-' }} (students table mein column nahi, hamesha "-") --}}
                <td>{{ optional($student->parent)->mother_name ?: '-' }}</td>
            </tr>
            @endif
            @if($template->show_admission_no)
            <tr>
                <td><strong>Admission No:</strong></td>
                <td>{{ $student->admission_no ?? '-' }}</td>
            </tr>
            @endif
            @if($template->show_roll_number)
            <tr>
                <td><strong>Roll Number:</strong></td>
                <td>{{ $enrollment->roll_no ?? '-' }}</td>
            </tr>
            @endif
            @if($template->show_class)
            <tr>
                <td><strong>Class:</strong></td>
                <td>{{ $enrollment->schoolClass->name ?? '-' }}</td>
            </tr>
            @endif
            @if($template->show_section)
            <tr>
                <td><strong>Section:</strong></td>
                <td>{{ $enrollment->section->name ?? '-' }}</td>
            </tr>
            @endif
            @if($template->show_dob)
            <tr>
                <td><strong>Date Of Birth:</strong></td>
                <td>{{ $student->date_of_birth ? \Carbon\Carbon::parse($student->date_of_birth)->format('d-m-Y') : '-' }}</td>
            </tr>
            @endif
            @if($template->show_exam_session)
            <tr>
                <td><strong>Exam Session:</strong></td>
                <td>{{ $exam->academicYear->name ?? '-' }}</td>
            </tr>
            @endif
            {{-- Division / Rank: classic never printed these two switches before; old templates have them off, so their print is unchanged --}}
            @if($template->show_division)
            <tr>
                <td><strong>Division:</strong></td>
                <td>{{ \App\Services\PrintDesignService::division($result->percentage ?? null, $result->status ?? null) }}</td>
            </tr>
            @endif
            @if($template->show_rank)
            <tr>
                <td><strong>Rank:</strong></td>
                <td>{{ $result->position ?? '-' }}</td>
            </tr>
            @endif
        </table>

        @if($template->show_photo)
        <img src="{{ $student->photo_url }}" class="student-photo">
        @endif
    </div>

    @if($sheet['body_text'])
    <div class="body-text">{{ $sheet['body_text'] }}</div>
    @endif

    {{-- T346: watermark behind the marks table (Background Position = "Behind marks table") --}}
    @if($bgs['table'])<div class="ep-wm-box"><img class="ep-wm" src="{{ $bgs['url'] }}" data-preview-img="background_image" style="width: {{ $bgs['size'] }}%; opacity: {{ $bgs['alpha'] }};" alt="">@endif
    {{-- T357 R2: a class with a practical part prints the wide Theory / Practical table (shared partial); other classes keep the table below exactly as before --}}
    @if(!empty($sheet['has_practical']))
    @include('partials.exam_print.practical_table', ['tableClass' => 'marks-table', 'leftClass' => '', 'details' => false, 'remark' => $template->show_remark])
    @else
    <table class="marks-table">
        <thead>
            <tr>
                <th>Subject</th>
                <th>Total Marks</th>
                <th>Pass Marks</th>{{-- T346 R2 plain marksheet: Pass column --}}
                <th>Obtained Marks</th>
                @if($template->show_remark)
                <th>Remark</th>
                @endif
            </tr>
        </thead>
        <tbody>
            {{-- old: $colspan = $template->show_remark ? 4 : 3; (before the Pass column) --}}
            @php $colspan = $template->show_remark ? 5 : 4; @endphp
            @forelse($subjects as $mark)
            <tr>
                <td>{{ $mark->subject->name ?? '-' }}</td>
                {{-- old: ExamSchedule query per row; the controller already puts max_marks on every mark --}}
                <td>{{ $mark->max_marks ?? '-' }}</td>
                <td>{{ $mark->passing_marks ?? '-' }}</td>
                <td>{{ $mark->marks_obtained ?? '-' }}</td>
                @if($template->show_remark)
                <td>{{ $loop->first ? ($result->grade->remark ?? '-') : '' }}</td>
                @endif
            </tr>
            @empty
            <tr>
                <td colspan="{{ $colspan }}" class="text-center">No marks recorded.</td>
            </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="totals-row">
                <td><strong>Total</strong></td>
                {{-- old: {{ $result->total_marks ?? '-' }} (every scheduled subject, e.g. 500 for a student with 2 subjects) --}}
                <td><strong>{{ \App\Services\PrintDesignService::sheetTotal($subjects, $result) ?? '-' }}</strong></td>
                <td>-</td>
                <td><strong>{{ $result->obtained_marks ?? '-' }}</strong></td>
                @if($template->show_remark)
                <td>-</td>
                @endif
            </tr>
        </tfoot>
    </table>
    @endif
    @if($bgs['table'])</div>@endif

    <table class="summary-table">
        <tr>
            <td class="label-cell">Marks In Words</td>
            <td class="value-cell">{{ ($result->obtained_marks ?? null) ? strtoupper(\App\Services\PrintDesignService::numberToWords($result->obtained_marks)) : '-' }}</td>
            <td class="label-cell">Percentage</td>
            <td class="value-cell">{{ $result->percentage ?? '-' }}%</td>
            {{-- old (T346 R2: plain marksheet has no Grade; Status is now "Result" + Position):
            <td class="label-cell">Grade</td>
            <td class="value-cell">{{ $result->grade->grade_name ?? '-' }}</td>
            <td class="label-cell">Status</td>
            <td class="value-cell">{{ $result->status ?? '-' }}</td> --}}
            <td class="label-cell">Result</td>
            {{-- old: $result->status (T355: "Promoted (1 Subject)" label) --}}
            <td class="value-cell">{{ $result->status_label ?? $result->status ?? '-' }}</td>
            <td class="label-cell">Position</td>
            {{-- old: <td class="value-cell"> (a value like "1 / 6" wrapped onto 2 lines) --}}
            <td class="value-cell nowrap">{{ \App\Services\PrintDesignService::positionText($result, $sheet['total_students'] ?? null) }}</td>
        </tr>
    </table>

    {{-- old: <div class="sign-row"> --}}
    <div class="sign-row {{ $template->show_head_signature ? 'two-line' : '' }}">
        <div class="sign-block">
            @if($template->left_sign)
            <img src="{{ $template->imageUrl('left_sign') }}" data-preview-img="left_sign">
            @endif
            <div class="sign-line">Class Teacher</div>
        </div>
        <div class="sign-block">
            @if($template->middle_sign)
            <img src="{{ $template->imageUrl('middle_sign') }}" data-preview-img="middle_sign">
            @endif
            @if($branding['stamp_url'])
            <img src="{{ $branding['stamp_url'] }}" class="stamp-img">
            @endif
            <div class="sign-line">Examiner</div>
        </div>
        <div class="sign-block">
            @if($branding['signature_url'])
            <img src="{{ $branding['signature_url'] }}">
            @elseif($template->right_sign)
            <img src="{{ $template->imageUrl('right_sign') }}" data-preview-img="right_sign">
            @endif
            <div class="sign-line">
                @if($template->show_head_signature)
                @if($branding['head_name'])<strong>{{ $branding['head_name'] }}</strong><br>@endif
                {{ $branding['head_title'] }}
                @else
                Principal
                @endif
            </div>
        </div>
    </div>

    @if($template->footer_text)
    <div class="footer-text">{{ $template->footer_text }}</div>
    @endif
    @if($template->printing_date)
    {{-- old: \Carbon\Carbon::parse($template->printing_date)->format('d-m-Y') (stale date saved on the template) --}}
    <div class="footer-text">Printed on: {{ now()->format('d-m-Y') }}</div>
    @endif

</div>
@endforeach
@if($isPreview)
</div>
@endif
