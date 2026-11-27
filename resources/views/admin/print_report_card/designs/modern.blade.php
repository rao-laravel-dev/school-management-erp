{{-- Modern report card (T346 R2): colour band header (template colour or school theme colour), one fixed A4 page per student.
     Same look as the Modern marksheet (admin/print_marksheet/designs/modern.blade.php) --}}
@include('partials.exam_print.base')
<style>
    .ep-page.modern .mo-band { background: var(--p); color: var(--on); padding: 5mm 10mm 4mm; }
    .ep-page.modern .mo-band .ep-logo { background: #fff; padding: .4mm; border-radius: 1.5mm; }
    .ep-page.modern .mo-stripe { height: 1.6mm; background: var(--a); }
    .ep-page.modern .mo-main { flex: 1; min-height: 0; overflow: hidden; display: flex; flex-direction: column; gap: 3mm; padding: 3.5mm 10mm 0; }
    .ep-page.modern .mo-title { color: var(--p); border-left: 1.8mm solid var(--p); padding-left: 3mm; text-align: left; font-size: 14pt; }
    .ep-page.modern .mo-foot { display: flex; flex-direction: column; gap: 2mm; padding: 2mm 10mm 4mm; }
    .ep-page.modern .mo-bottom { height: 3mm; background: var(--p); }
    .ep-page.modern .ep-summary .v, .ep-page.modern .rc-box .rc-v { color: var(--p); }
    .ep-page.modern .rc-box { border-color: var(--p); }
    .ep-page.modern table.rc-skill th { background: var(--p); color: var(--on); }
    .ep-page.modern .ep-sign-line { border-top-color: var(--p); }
    /* report card has more sections than a marksheet: smaller header in landscape */
    .ep-page.modern.landscape .mo-band { padding: 2.5mm 10mm 2mm; }
    .ep-page.modern.landscape .mo-main { gap: 2mm; padding-top: 2mm; }
    .ep-page.modern.landscape .mo-foot { padding: 1mm 10mm 2mm; gap: 1mm; }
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
<div class="ep-page modern flow {{ $orientation }} {{ \App\Services\PrintDesignService::fitLevel($subjects->count(), $orientation, true, true) }} {{ \App\Services\PrintDesignService::cardFit($subjects->count(), $template, $sheet) }} {{ $bgs['layer'] ? 'has-bg-layer' : '' }}"
    style="--p: {{ $branding['primary'] }}; --on: {{ $branding['on_primary'] }}; --a: {{ $branding['accent'] }};@if($bgs['legacy']) background-image: url('{{ $bg }}');@endif">
    @if($bgs['layer'])
    <img class="ep-bg-full" src="{{ $bgs['url'] }}" data-preview-img="background_image" style="opacity: {{ $bgs['alpha'] }};" alt="">
    @endif
    <div class="mo-band">
        @include('partials.exam_print.brand_header', ['lines' => [$exam->name, ($exam->academicYear->name ?? null) ? 'Session ' . $exam->academicYear->name : null]])
    </div>
    <div class="mo-stripe"></div>
    <div class="mo-main">
        <div class="ep-doc-title mo-title">Report Card</div>
        @include('admin.print_report_card.designs._card_body')
    </div>
    <div class="mo-foot">
        {{-- old: signatures include + footerText + "Printed on" lines (same markup now in the shared footer partial) --}}
        @include('partials.exam_print.footer', ['labels' => ['left' => 'Class Teacher', 'middle' => 'Examiner', 'right' => 'Principal'], 'footerText' => $sheet['footerText'], 'showDate' => (bool) $template->show_printing_date])
    </div>
    <div class="mo-bottom"></div>
</div>
@endforeach
