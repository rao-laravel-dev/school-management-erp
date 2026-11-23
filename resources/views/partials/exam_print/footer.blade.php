{{-- Shared footer (T346 R2): signature row + footer text + "Printed on: today". Outputs siblings only (no wrapper), so the parent keeps its own gap / pinning.
     $template, $branding, $labels (left / middle / right), $footerText (string|null), $showDate (bool).
     Slots, uploads and Site Settings images follow partials/exam_print/signatures (unchanged) --}}
@include('partials.exam_print.signatures', ['labels' => $labels])
@if($footerText)
<div class="ep-footer-text">{{ $footerText }}</div>
@endif
@if($showDate)
{{-- the date is always today (the template only has the show / hide switch) --}}
<div class="ep-footer-text">Printed on: {{ now()->format('d-m-Y') }}</div>
@endif
