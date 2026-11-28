{{-- Student Ledger PDF (T347 R2, dompdf): table layout only, no flex / grid. $student, $enrollment, $statement, $siteSetting, $logoPath --}}
@php
    $fmtBal = fn($v) => $v < 0 ? number_format(abs($v), 2) . ' Adv' : number_format($v, 2);
    $className = $enrollment ? trim(($enrollment->schoolClass->name ?? '-') . ' - ' . ($enrollment->section->name ?? '-')) : '-';
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 30px 30px 45px 30px; }
        body { font-family: sans-serif; font-size: 10px; color: #222; }
        table { width: 100%; border-collapse: collapse; }
        .head td { border: none; padding: 0; vertical-align: middle; }
        .head { border-bottom: 2px solid #1e3a5f; margin-bottom: 8px; padding-bottom: 6px; }
        /* old: .school 16px, .sub 9px. Now like the marksheet header: bigger bold name, centred next to the logo */
        .school { font-size: 22px; font-weight: bold; margin: 0; }
        .sub { font-size: 10px; color: #555; margin: 3px 0 0; }
        .title { text-align: center; font-size: 12px; font-weight: bold; margin: 6px 0; }
        .info td { border: none; padding: 2px 4px; font-size: 10px; }
        .data th, .data td { border: 1px solid #666; padding: 4px; vertical-align: top; }
        .data th { background: #e9ecef; text-align: left; }
        .r { text-align: right; }
        .excluded td { background: #e2e3e5; color: #555; }
        .pending td { background: #f8d7da; color: #842029; }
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

    <div class="title">Student Fee Ledger{{ $statement['year'] ? ' - ' . $statement['year']->name : '' }}</div>

    <table class="info" style="margin-bottom: 6px;">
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
                <span style="background: #dc3545; color: #fff; padding: 1px 6px; font-weight: bold;">Defaulter</span>
                {{ $header['overdue_months'] }} overdue month(s), Rs. {{ number_format($header['overdue_amount'], 2) }}
                @else
                <span style="background: #198754; color: #fff; padding: 1px 6px; font-weight: bold;">Clear</span>
                @endif
            </td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 62px;">Date</th>
                <th>Description</th>
                <th class="r" style="width: 60px;">Amount</th>
                <th class="r" style="width: 55px;">Discount</th>
                <th class="r" style="width: 60px;">Paid</th>
                <th class="r" style="width: 70px;">Balance</th>
            </tr>
        </thead>
        <tbody>
            @if($statement['opening'] !== null)
            <tr style="font-weight: bold;">
                <td colspan="5">Opening Balance</td>
                <td class="r">{{ $fmtBal($statement['opening']) }}</td>
            </tr>
            @endif
            @forelse($statement['rows'] as $row)
            <tr class="{{ $row->excluded ? 'excluded' : ($row->type === 'pending_late' ? 'pending' : '') }}">
                <td>{{ \Carbon\Carbon::parse($row->date)->format('d-m-Y') }}</td>
                <td>
                    {{ $row->description }}{{ $row->excluded ? ' (Excluded)' : ($row->type === 'pending_late' ? ' (Pending)' : '') }}
                    @if($row->method)
                    <br><small>{{ ucfirst(str_replace('_', ' ', $row->method)) }}</small>
                    @endif
                </td>
                <td class="r">{{ $row->debit > 0 || $row->amount > 0 ? number_format($row->amount, 2) : '' }}</td>
                <td class="r">{{ $row->discount > 0 ? number_format($row->discount, 2) : '' }}</td>
                <td class="r">{{ $row->paid > 0 ? number_format($row->paid, 2) : '' }}</td>
                <td class="r">{{ $row->balance === null ? '-' : $fmtBal($row->balance) }}</td>
            </tr>
            @empty
            @if($statement['opening'] === null)
            <tr><td colspan="6" style="text-align: center;">No fee records found for this student.</td></tr>
            @endif
            @endforelse
        </tbody>
        <tfoot>
            <tr style="font-weight: bold; background: #e9ecef;">
                <td colspan="2" class="r">Totals</td>
                <td class="r">{{ number_format($statement['totals']['amount'], 2) }}</td>
                <td class="r">{{ number_format($statement['totals']['discount'], 2) }}</td>
                <td class="r">{{ number_format($statement['totals']['paid'], 2) }}</td>
                <td class="r">{{ $fmtBal($statement['totals']['closing']) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="foot">Grey rows: excluded fees (not counted). Red rows: pending late fee (counted).</div>
    {{-- old: Accountant / Stamp / Principal signature block. Now a computer generated note, like the fee receipt --}}
    <div class="foot">Computer generated statement, no signature required.</div>
    <div class="foot">Printed on: {{ now()->format('d-m-Y') }}</div>
</body>

</html>
