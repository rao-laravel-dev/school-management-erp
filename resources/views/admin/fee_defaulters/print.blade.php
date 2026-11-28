{{-- Fee Defaulters print page (T352): A4 landscape, standalone, same style as the Student Ledger print. $rows, $cards, $totals, $filterText, $siteSetting --}}
@php
    // Shared header partial needs these (same shape as the Student Ledger print): all switches ON, no template images
    $branding = \App\Services\PrintDesignService::branding($siteSetting, (object) ['show_school_logo' => true, 'show_head_signature' => true, 'show_stamp' => true, 'primary_color' => null, 'accent_color' => null]);
    $template = (object) ['header_image' => null, 'left_logo' => null, 'right_logo' => null, 'left_sign' => null, 'middle_sign' => null, 'right_sign' => null, 'show_parent_sign' => false, 'show_head_signature' => true];
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Fee Defaulters Report</title>
    <link rel="icon" href="{{ $siteSetting->icon_url ?: asset('backend/assets/images/favicon-32x32.png') }}" />
    @include('partials.exam_print.base')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 20px; background: #eee; font-family: Arial, sans-serif; font-size: 10pt; color: #222; }
        .fd-page { width: 281mm; margin: 0 auto; background: #fff; padding: 6mm; box-shadow: 0 2px 10px rgba(0, 0, 0, .25); }
        .fd-toolbar { width: 281mm; margin: 0 auto 10px; text-align: right; }
        .fd-toolbar button { padding: 6px 16px; font-size: 14px; border: 1px solid #1e3a5f; border-radius: 4px; background: #1e3a5f; color: #fff; cursor: pointer; }
        .fd-head { text-align: center; border-bottom: .5mm solid #1e3a5f; padding-bottom: 3mm; margin-bottom: 3mm; }
        .fd-title { text-align: center; font-size: 12pt; font-weight: bold; margin: 2mm 0 1mm; }
        .fd-filter { text-align: center; font-size: 9pt; color: #444; margin-bottom: 2mm; }
        .fd-summary { text-align: center; font-size: 9.5pt; margin-bottom: 3mm; }
        table { width: 100%; border-collapse: collapse; }
        .fd-table th, .fd-table td { border: .3mm solid #666; padding: 1.1mm 1.5mm; font-size: 8.5pt; vertical-align: top; }
        .fd-table th { background: #e9ecef; text-align: left; }
        .fd-table thead { display: table-header-group; }
        .fd-table tr { page-break-inside: avoid; }
        .fd-r { text-align: right; }
        .fd-foot { text-align: center; font-size: 8.5pt; color: #555; margin-top: 4mm; }
        @media print {
            @page { size: A4 landscape; margin: 8mm; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            body { background: #fff !important; padding: 0; }
            .fd-page { width: auto; box-shadow: none; padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>

<body>
    <div class="fd-toolbar no-print">
        <button type="button" onclick="window.print()">Print</button>
    </div>

    <div class="fd-page" id="fee-defaulters-print">
        <div class="fd-head">
            @include('partials.exam_print.brand_header', ['lines' => []])
        </div>

        <div class="fd-title">Fee Defaulters Report</div>
        <div class="fd-filter">{{ $filterText }}</div>
        <div class="fd-summary">
            <strong>Defaulters:</strong> {{ number_format($cards['defaulters']) }} &nbsp;|&nbsp;
            <strong>Outstanding (incl. late fee):</strong> Rs. {{ number_format($cards['outstanding'], 2) }} &nbsp;|&nbsp;
            <strong>Unpaid {{ $cards['unpaid_month'] }}:</strong> Rs. {{ number_format($cards['unpaid_amount'], 2) }} ({{ number_format($cards['unpaid_students']) }}) &nbsp;|&nbsp;
            <strong>Overdue more than 1 month:</strong> {{ number_format($cards['over_one_month']) }}
        </div>

        <table class="fd-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Admission No</th>
                    <th>Student</th>
                    <th>Roll No</th>
                    <th>Class / Section</th>
                    <th>Months Due</th>
                    <th class="fd-r">Amount Due</th>
                    <th class="fd-r">Late Fee</th>
                    <th class="fd-r">Total</th>
                    <th>Last Payment</th>
                    <th>Parent Phone</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $i => $r)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $r['admission_no'] }}</td>
                    <td>{{ $r['name'] }}</td>
                    <td>{{ $r['roll_no'] }}</td>
                    <td>{{ $r['class_section'] }}</td>
                    <td>{{ $r['months'] }} ({{ $r['month_text'] }})</td>
                    <td class="fd-r">{{ number_format($r['balance'], 2) }}</td>
                    <td class="fd-r">{{ number_format($r['late_fee'], 2) }}</td>
                    <td class="fd-r"><strong>{{ number_format($r['total'], 2) }}</strong></td>
                    <td>{{ $r['last_payment'] ? $r['last_payment']->format('d-m-Y') : '-' }}</td>
                    <td>{{ $r['phone'] ?: '-' }}</td>
                </tr>
                @empty
                <tr><td colspan="11" style="text-align: center;">No defaulters found for this filter.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr style="font-weight: bold; background: #e9ecef;">
                    <td colspan="6" class="fd-r">Totals ({{ count($rows) }} students)</td>
                    <td class="fd-r">{{ number_format($totals['balance'], 2) }}</td>
                    <td class="fd-r">{{ number_format($totals['late_fee'], 2) }}</td>
                    <td class="fd-r">{{ number_format($totals['total'], 2) }}</td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>

        <div class="fd-foot">Amounts are the overdue standing as of today (unpaid / partial fees past the due date + pending late fee).</div>
        <div class="fd-foot">Computer generated statement, no signature required.</div>
        <div class="fd-foot">Printed on: {{ now()->format('d-m-Y') }}</div>
    </div>

    {{-- School name stays on ONE line: font shrinks (min 12pt) until it fits, same as the Student Ledger print --}}
    <script>
        (function() {
            function fit() {
                document.querySelectorAll('.ep-school').forEach(function(el) {
                    el.style.fontSize = '';
                    var size = parseFloat(getComputedStyle(el).fontSize) * 0.75; // px -> pt
                    var range = document.createRange();
                    range.selectNodeContents(el);
                    while (range.getBoundingClientRect().width > el.clientWidth && size > 12) {
                        size -= 0.5;
                        el.style.fontSize = size + 'pt';
                    }
                });
            }
            fit();
            window.addEventListener('load', fit);
        })();
        window.onload = function() { window.print(); };
    </script>
</body>

</html>
