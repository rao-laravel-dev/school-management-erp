{{-- Fee Defaulters PDF (T352, dompdf, A4 landscape): table layout only, no flex / grid, no photos. $rows, $cards, $totals, $filterText, $siteSetting, $logoPath --}}
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 30px 30px 45px 30px; }
        body { font-family: sans-serif; font-size: 9px; color: #222; }
        table { width: 100%; border-collapse: collapse; }
        .head td { border: none; padding: 0; vertical-align: middle; }
        .head { border-bottom: 2px solid #1e3a5f; margin-bottom: 8px; padding-bottom: 6px; }
        .school { font-size: 22px; font-weight: bold; margin: 0; }
        .sub { font-size: 10px; color: #555; margin: 3px 0 0; }
        .title { text-align: center; font-size: 12px; font-weight: bold; margin: 6px 0 2px; }
        .filter { text-align: center; font-size: 9px; color: #444; margin-bottom: 4px; }
        .summary { text-align: center; font-size: 9.5px; margin-bottom: 6px; }
        .data th, .data td { border: 1px solid #666; padding: 3px; vertical-align: top; }
        .data th { background: #e9ecef; text-align: left; }
        .data thead { display: table-header-group; }
        .data tr { page-break-inside: avoid; }
        .r { text-align: right; }
        .foot { text-align: center; font-size: 8.5px; color: #555; margin-top: 8px; }
    </style>
</head>

<body>
    <table class="head">
        <tr>
            <td style="width: 90px;">
                @if($logoPath)
                <img src="{{ $logoPath }}" style="max-height: 60px; max-width: 80px;">
                @endif
            </td>
            <td style="text-align: center;">
                <p class="school">{{ $siteSetting->school_name }}</p>
                <p class="sub">
                    {{ $siteSetting->address }}
                    @if($siteSetting->phone) | Ph: {{ $siteSetting->phone }} @endif
                    @if($siteSetting->email) | {{ $siteSetting->email }} @endif
                </p>
            </td>
            <td style="width: 90px;"></td>
        </tr>
    </table>

    <div class="title">Fee Defaulters Report</div>
    <div class="filter">{{ $filterText }}</div>
    <div class="summary">
        <strong>Defaulters:</strong> {{ number_format($cards['defaulters']) }} |
        <strong>Outstanding (incl. late fee):</strong> Rs. {{ number_format($cards['outstanding'], 2) }} |
        <strong>Unpaid {{ $cards['unpaid_month'] }}:</strong> Rs. {{ number_format($cards['unpaid_amount'], 2) }} ({{ number_format($cards['unpaid_students']) }}) |
        <strong>Overdue more than 1 month:</strong> {{ number_format($cards['over_one_month']) }}
    </div>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 18px;">#</th>
                <th style="width: 55px;">Adm. No</th>
                <th>Student</th>
                <th style="width: 28px;">Roll</th>
                <th style="width: 70px;">Class / Section</th>
                <th style="width: 95px;">Months Due</th>
                <th class="r" style="width: 55px;">Amount Due</th>
                <th class="r" style="width: 45px;">Late Fee</th>
                <th class="r" style="width: 58px;">Total</th>
                <th style="width: 52px;">Last Payment</th>
                <th style="width: 62px;">Parent Phone</th>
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
                <td class="r">{{ number_format($r['balance'], 2) }}</td>
                <td class="r">{{ number_format($r['late_fee'], 2) }}</td>
                <td class="r"><strong>{{ number_format($r['total'], 2) }}</strong></td>
                <td>{{ $r['last_payment'] ? $r['last_payment']->format('d-m-Y') : '-' }}</td>
                <td>{{ $r['phone'] ?: '-' }}</td>
            </tr>
            @empty
            <tr><td colspan="11" style="text-align: center;">No defaulters found for this filter.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr style="font-weight: bold; background: #e9ecef;">
                <td colspan="6" class="r">Totals ({{ count($rows) }} students)</td>
                <td class="r">{{ number_format($totals['balance'], 2) }}</td>
                <td class="r">{{ number_format($totals['late_fee'], 2) }}</td>
                <td class="r">{{ number_format($totals['total'], 2) }}</td>
                <td colspan="2"></td>
            </tr>
        </tfoot>
    </table>

    <div class="foot">Amounts are the overdue standing as of today (unpaid / partial fees past the due date + pending late fee).</div>
    <div class="foot">Computer generated statement, no signature required.</div>
    <div class="foot">Printed on: {{ now()->format('d-m-Y') }}</div>
</body>

</html>
