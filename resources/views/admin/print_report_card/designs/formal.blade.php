{{-- Formal report card (T346 R2): plain serif, double border frame in the template / school colour, one fixed A4 page per student.
     Same look as the Formal marksheet (admin/print_marksheet/designs/formal.blade.php) --}}
@include('partials.exam_print.base')
<style>
    .ep-page.formal { padding: 3mm; font-family: 'Times New Roman', 'DejaVu Serif', serif; }
    .ep-page.formal .fo-frame { flex: 1; min-height: 0; overflow: hidden; display: flex; flex-direction: column; gap: 3mm; border: .7mm solid var(--p); outline: .3mm solid var(--p); outline-offset: 1mm; margin: 1.5mm; padding: 4mm 9mm 3mm; } /* old: padding 5mm 9mm 4mm (frame + page was taller than the printable area) */
    .ep-page.formal .fo-head { padding-bottom: 2.5mm; border-bottom: .5mm solid var(--p); }
    .ep-page.formal .ep-school { color: var(--p); text-transform: uppercase; letter-spacing: .5pt; }
    .ep-page.formal .fo-title { color: var(--p); font-size: 13pt; }
    .ep-page.formal .fo-main { flex: 1; min-height: 0; overflow: hidden; display: flex; flex-direction: column; gap: 3mm; }
    .ep-page.formal table.ep-table th { background: transparent; color: #000; border-bottom: .6mm solid var(--p); }
    .ep-page.formal table.ep-table tfoot td { background: transparent; border-top: .6mm solid var(--p); }
    .ep-page.formal .ep-summary, .ep-page.formal .rc-box { border-color: var(--p); }
    .ep-page.formal .ep-summary > div { border-left-color: var(--p); }
    .ep-page.formal table.rc-skill th { background: transparent; border-bottom: .5mm solid var(--p); }
    .ep-page.formal .ep-sign-line { border-top-color: #000; }
    .ep-page.formal.landscape .fo-frame { gap: 2mm; padding: 3mm 9mm 2.5mm; }
    .ep-page.formal.landscape .fo-head { padding-bottom: 1.5mm; }
    .ep-page.formal.landscape .fo-main { gap: 2mm; }
</style>

@foreach($sheets as $sheet)
@php
    $enrollment = $sheet['enrollment'];
    $student = $sheet['student'] ?? $enrollment->student;
    $result = $sheet['result'];
    $subjects = $sheet['subjectMarks'];
    $bg = $template->imageUrl('background_image');
    $bgs = \App\Services\PrintDesignService::background($template); // T346 background / watermark
@endphp
{{-- old style: @if($bg && !str_starts_with($bg, 'data:')) background-image (now only whole page + 100%; the others use an <img> layer / watermark) --}}
{{-- flow: the card is at least one A4 page and grows with its content (nothing is clipped); the footer sits at the bottom of a short card --}}
{{-- old: cardFit($subjects->count(), $template) (no $sheet); print.blade.php now re-fits every card by its real height --}}
<div class="ep-page formal flow {{ $orientation }} {{ \App\Services\PrintDesignService::fitLevel($subjects->count(), $orientation, true, true) }} {{ \App\Services\PrintDesignService::cardFit($subjects->count(), $template, $sheet) }} {{ $bgs['layer'] ? 'has-bg-layer' : '' }}"
    style="--p: {{ $branding['primary'] }}; --on: {{ $branding['on_primary'] }}; --a: {{ $branding['accent'] }};@if($bgs['legacy']) background-image: url('{{ $bg }}');@endif">
    @if($bgs['layer'])
    <img class="ep-bg-full" src="{{ $bgs['url'] }}" data-preview-img="background_image" style="opacity: {{ $bgs['alpha'] }};" alt="">
    @endif
    <div class="fo-frame">
        <div class="fo-head">
            @include('partials.exam_print.brand_header', ['lines' => [$exam->name, ($exam->academicYear->name ?? null) ? 'Session ' . $exam->academicYear->name : null]])
        </div>
        <div class="fo-main">
            <div class="ep-doc-title fo-title">Report Card</div>
            @include('admin.print_report_card.designs._card_body')
        </div>
        {{-- old: signatures include + footerText + "Printed on" lines (same markup now in the shared footer partial) --}}
        @include('partials.exam_print.footer', ['labels' => ['left' => 'Class Teacher', 'middle' => 'Examiner', 'right' => 'Principal'], 'footerText' => $sheet['footerText'], 'showDate' => (bool) $template->show_printing_date])
    </div>
</div>
@endforeach
