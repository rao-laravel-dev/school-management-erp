{{-- Student Ledger print page (T347 R2): A4 portrait, standalone. $student, $enrollment, $statement, $siteSetting --}}
@php
    $fmtBal = fn($v) => $v < 0 ? number_format(abs($v), 2) . ' Adv' : number_format($v, 2);
    // Shared header / signature partials need these (same shape as the certificate print): all switches ON, no template images
    $branding = \App\Services\PrintDesignService::branding($siteSetting, (object) ['show_school_logo' => true, 'show_head_signature' => true, 'show_stamp' => true, 'primary_color' => null, 'accent_color' => null]);
    $template = (object) ['header_image' => null, 'left_logo' => null, 'right_logo' => null, 'left_sign' => null, 'middle_sign' => null, 'right_sign' => null, 'show_parent_sign' => false, 'show_head_signature' => true];
    $className = $enrollment ? trim(($enrollment->schoolClass->name ?? '-') . ' - ' . ($enrollment->section->name ?? '-')) : '-';
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Student Ledger - {{ $student->admission_no }}</title>
    <link rel="icon" href="{{ $siteSetting->icon_url ?: asset('backend/assets/images/favicon-32x32.png') }}" />
    {{-- Shared header / signature CSS of the marksheet print (.ep-head, .ep-school, .ep-sign-*) --}}
    @include('partials.exam_print.base')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 20px; background: #eee; font-family: Arial, sans-serif; font-size: 10pt; color: #222; }
        .sl-page { width: 194mm; margin: 0 auto; background: #fff; padding: 6mm; box-shadow: 0 2px 10px rgba(0, 0, 0, .25); }
        .sl-toolbar { width: 194mm; margin: 0 auto 10px; text-align: right; }
        .sl-toolbar button { padding: 6px 16px; font-size: 14px; border: 1px solid #1e3a5f; border-radius: 4px; background: #1e3a5f; color: #fff; cursor: pointer; }
        .sl-head { text-align: center; border-bottom: .5mm solid #1e3a5f; padding-bottom: 3mm; margin-bottom: 3mm; }
        .sl-head img { max-height: 18mm; max-width: 30mm; vertical-align: middle; margin-right: 4mm; }
        .sl-school { font-size: 16pt; font-weight: bold; margin: 0; }
        .sl-contact { font-size: 8.5pt; color: #555; margin: 1mm 0 0; }
        .sl-title { text-align: center; font-size: 12pt; font-weight: bold; margin: 2mm 0; }
        table { width: 100%; border-collapse: collapse; }
        .sl-info td { padding: 1mm 2mm; font-size: 9.5pt; }
        .sl-table th, .sl-table td { border: .3mm solid #666; padding: 1.2mm 1.6mm; font-size: 9pt; vertical-align: top; }
        .sl-table th { background: #e9ecef; text-align: left; }
        .sl-table thead { display: table-header-group; }
        .sl-table tr { page-break-inside: avoid; }
        .sl-r { text-align: right; }
        .sl-excluded td { background: #e2e3e5; color: #555; }
        .sl-pending td { background: #f8d7da; color: #842029; }
        .sl-foot { text-align: center; font-size: 8.5pt; color: #555; margin-top: 4mm; }
        @media print {
            @page { size: A4 portrait; margin: 8mm; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            body { background: #fff !important; padding: 0; }
            .sl-page { width: auto; box-shadow: none; padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>

<body>
    <div class="sl-toolbar no-print">
        <button type="button" onclick="window.print()">Print</button>
    </div>

    <div class="sl-page" id="student-ledger-print">
        {{-- old: own logo + school name + contact markup. Now the shared marksheet / report card header (partials/exam_print/brand_header) --}}
        <div class="sl-head">
            @include('partials.exam_print.brand_header', ['lines' => []])
        </div>

        <div class="sl-title">Student Fee Ledger{{ $statement['year'] ? ' - ' . $statement['year']->name : '' }}</div>

        <table class="sl-info" style="margin-bottom: 3mm;">
            <tr>
                <td><strong>Name:</strong> {{ $student->full_name }}{{ $student->trashed() ? ' (Deleted)' : '' }}</td>
                <td><strong>GR / Admission No:</strong> {{ $student->admission_no }}</td>
            </tr>
            <tr>
                <td><strong>Father Name:</strong> {{ $student->parent->father_name ?? '-' }}</td>
                <td><strong>Last Class:</strong> {{ $className }}</td>
            </tr>
            {{-- T358: admission date, status date, Defaulter / Clear --}}
            <tr>
                <td><strong>Admission Date:</strong> {{ $header['admission_date'] ? $header['admission_date']->format('d-m-Y') : '-' }}</td>
                <td>
                    @if($header['status_label'])
                    <strong>{{ $header['status_label'] }}:</strong> {{ $header['status_date'] ? $header['status_date']->format('d-m-Y') : '-' }}{{ $header['status_approx'] ? ' (approx.)' : '' }}
                    @endif
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <strong>Fee Status:</strong>
                    @if($header['defaulter'])
                    <span style="background: #dc3545; color: #fff; padding: .3mm 2mm; border-radius: 1mm; font-weight: bold;">Defaulter</span>
                    {{ $header['overdue_months'] }} overdue month(s), Rs. {{ number_format($header['overdue_amount'], 2) }}
                    @else
                    <span style="background: #198754; color: #fff; padding: .3mm 2mm; border-radius: 1mm; font-weight: bold;">Clear</span>
                    @endif
                </td>
            </tr>
        </table>

        <table class="sl-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Description</th>
                    <th class="sl-r">Amount</th>
                    <th class="sl-r">Discount</th>
                    <th class="sl-r">Paid</th>
                    <th class="sl-r">Balance</th>
                </tr>
            </thead>
            <tbody>
                @if($statement['opening'] !== null)
                <tr style="font-weight: bold;">
                    <td colspan="5">Opening Balance</td>
                    <td class="sl-r">{{ $fmtBal($statement['opening']) }}</td>
                </tr>
                @endif
                @forelse($statement['rows'] as $row)
                <tr class="{{ $row->excluded ? 'sl-excluded' : ($row->type === 'pending_late' ? 'sl-pending' : '') }}">
                    <td>{{ \Carbon\Carbon::parse($row->date)->format('d-m-Y') }}</td>
                    <td>
                        {{ $row->description }}{{ $row->excluded ? ' (Excluded)' : ($row->type === 'pending_late' ? ' (Pending)' : '') }}
                        @if($row->method)
                        <br><small>{{ ucfirst(str_replace('_', ' ', $row->method)) }}</small>
                        @endif
                    </td>
                    <td class="sl-r">{{ $row->debit > 0 || $row->amount > 0 ? number_format($row->amount, 2) : '' }}</td>
                    <td class="sl-r">{{ $row->discount > 0 ? number_format($row->discount, 2) : '' }}</td>
                    <td class="sl-r">{{ $row->paid > 0 ? number_format($row->paid, 2) : '' }}</td>
                    <td class="sl-r">{{ $row->balance === null ? '—' : $fmtBal($row->balance) }}</td>
                </tr>
                @empty
                @if($statement['opening'] === null)
                <tr><td colspan="6" style="text-align: center;">No fee records found for this student.</td></tr>
                @endif
                @endforelse
            </tbody>
            <tfoot>
                <tr style="font-weight: bold; background: #e9ecef;">
                    <td colspan="2" class="sl-r">Totals</td>
                    <td class="sl-r">{{ number_format($statement['totals']['amount'], 2) }}</td>
                    <td class="sl-r">{{ number_format($statement['totals']['discount'], 2) }}</td>
                    <td class="sl-r">{{ number_format($statement['totals']['paid'], 2) }}</td>
                    <td class="sl-r">{{ $fmtBal($statement['totals']['closing']) }}</td>
                </tr>
            </tfoot>
        </table>

        <div class="sl-foot">Grey rows: excluded fees (not counted). Red rows: pending late fee (counted).</div>
        {{-- old: shared signature row (Accountant / Stamp / Principal). Now a computer generated note, like the fee receipt --}}
        <div class="sl-foot">Computer generated statement, no signature required.</div>
        <div class="sl-foot">Printed on: {{ now()->format('d-m-Y') }}</div>
    </div>

    {{-- School name stays on ONE line: font shrinks (min 12pt) until it fits, same as the marksheet / certificate print --}}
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
