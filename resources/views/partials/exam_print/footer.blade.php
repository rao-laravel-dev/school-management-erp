{{-- Shared footer (T346 R2): signature row + footer text + "Printed on: today". Outputs siblings only (no wrapper), so the parent keeps its own gap / pinning.
     $template, $branding, $labels (left / middle / right), $footerText (string|null), $showDate (bool).
     Slots, uploads and Site Settings images follow partials/exam_print/signatures (unchanged).
     layout => 'certificate' (certificate designs): 2 slots, stamp (no line) | Principal (Site Settings signature + name / title), styled by the design's own classes;
     needs $branding, $prefix (cc / el / md / fm / ry) and $showDate; "Printed on" sits in the empty middle third. Default layout = 'exam' (unchanged) --}}
@if(($layout ?? 'exam') === 'certificate')
<div class="{{ $prefix }}-foot-left">
    @if($branding['stamp_url'])
    <img class="{{ $prefix }}-stamp" src="{{ $branding['stamp_url'] }}" alt="">
    @endif
</div>
@if($showDate)
<div class="ep-footer-text ep-cert-date">Printed on: {{ now()->format('d-m-Y') }}</div>
@endif
<div>
    @if($branding['signature_url'])
    <img class="{{ $prefix }}-sign-img" src="{{ $branding['signature_url'] }}" alt="">
    @endif
    <div class="{{ $prefix }}-sign-line">
        @if($branding['head_name'])<strong>{{ $branding['head_name'] }}</strong><br>@endif
        {{ $branding['head_title'] }}
    </div>
</div>
@else
@include('partials.exam_print.signatures', ['labels' => $labels])
@if($footerText)
<div class="ep-footer-text">{{ $footerText }}</div>
@endif
@if($showDate)
{{-- the date is always today (the template only has the show / hide switch) --}}
<div class="ep-footer-text">Printed on: {{ now()->format('d-m-Y') }}</div>
@endif
@endif
