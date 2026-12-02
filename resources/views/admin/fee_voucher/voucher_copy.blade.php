@php
$student = $item['student'];
$headTotal = (float) $item['heads']->sum('amount');
$monthBox = str_replace(' ', '-', $item['monthLabel']);
// T369: logos + Payment Methods only on the Student Fee Slip; many bill lines = denser rows
$isStudent = $copyLabel === 'STUDENT FEE SLIP';
$density = $density ?? 2;
$dense = $item['lineCount'] > 4;
@endphp

{{-- old: <div class="copy-box {{ $compact ? 'compact' : '' }}"> --}}
<div class="copy-box {{ $compact ? 'compact' : '' }} {{ $sizeClass ?? '' }} {{ $compact ? '' : 'd' . ($density ?? 2) }}">
{{-- old: {{ $dense ? 'dense' : '' }} (lineCount > 4); now the density step d0..d4 comes from the whole voucher content, see voucher_pdf --}}

    @if($compact)
    {{-- T369: compact School / Bank copy (3-copy mode): name, SB ID, GR no, voucher no, dates, the two totals, 1Bill lines --}}
    <div class="copy-label">{{ $copyLabel }}</div>

    <table class="head-wrap">
        <tr>
            @if($logo)
            {{-- old: width: 30px (logo +20%, then +10%: 40px) --}}<td style="width: 40px;"><img class="logo" src="{{ $logo }}" alt=""></td>
            @endif
            <td>
                <p class="school-name">{{ $school->school_name ?: config('app.name') }}</p>
            </td>
            <td style="width: 105px;">
                <div class="month-box">{{ $monthBox }}</div>
            </td>
        </tr>
    </table>

    @if($v->status === 'paid')
    <div class="paid-stamp">PAID{{ $v->paid_at ? ' - ' . $v->paid_at->format('d-m-Y') : '' }}</div>
    @endif

    @if($item['onebill'])
    <div class="onebill-lines">
        {{-- old: <div>1Bill Invoice No.: <strong>{{ invoice }}</strong></div> (label was not bold) --}}
        <div><strong>1Bill Invoice No.: {{ $item['numbers']['invoice'] ?: '-' }}</strong></div>
        @if($item['consumerLabel'])
        <div><strong>{{ $item['consumerLabel'] }}: {{ $item['numbers']['consumer'] ?: '-' }}</strong></div>
        @endif
    </div>
    @endif

    <table class="info-table">
        <tr>
            <td style="width: 46%;">
                <div>Name: <strong>{{ $student->full_name }}</strong></div>
                <div>SB ID: {{ $student->id }} &nbsp; GR No: {{ $student->admission_no }}</div>
            </td>
            <td>
                <div>Voucher No: <strong>{{ $v->voucher_no }}</strong> &nbsp; Issue: {{ $v->issue_date->format('d-m-Y') }}</div>
                <div>Due: <strong>{{ $v->due_date->format('d-m-Y') }}</strong>@if($item['validityDate']) &nbsp; Validity: {{ $item['validityDate']->format('d-m-Y') }}@endif</div>
            </td>
            <td style="width: 48px;">
                <div class="barcode-wrap"><img src="data:image/png;base64,{{ $barcode }}" alt=""></div>
            </td>
        </tr>
    </table>

    @if($item['overdue'])
    <div class="overdue-bar">DUE DATE PASSED ({{ $v->due_date->format('d-m-Y') }}) - PAYABLE NOW: Rs {{ $money($v->amount_after_due) }}</div>
    @endif

    <table class="sum-table">
        <tr class="total {{ $item['overdue'] ? 'expired' : '' }}">
            <td>Total amount before due date{{ $item['overdue'] ? ' (expired)' : '' }}</td>
            <td class="amt">{{ $money($v->amount_before_due) }}</td>
        </tr>
        <tr class="total">
            <td>Total amount after due date</td>
            <td class="amt">{{ $money($v->amount_after_due) }}</td>
        </tr>
    </table>

    @if($bank && $copyLabel === 'BANK COPY')
    <div class="box"><strong>Bank:</strong> {{ $bank->bank_name }} | Title: {{ $bank->account_title }} | Account No: {{ $bank->account_number }}@if($bank->branch_name) | Branch: {{ $bank->branch_name }}@endif</div>
    @endif
    @else

    <div class="copy-label">{{ $copyLabel }}</div>

    {{-- old: 1Bill Invoice No. lines were here, above the header; moved below the header row (see after head-wrap) --}}

    <table class="head-wrap">
        <tr>
            @if($logo)
            <td style="width: {{ $compact ? 40 : 53 }}px;"><img class="logo" src="{{ $logo }}" alt=""></td>
            @endif
            <td>
                <p class="school-name">{{ $school->school_name ?: config('app.name') }}</p>
                {{-- T369: crowded voucher (step d6) prints address and phone on one line --}}
                @if($density >= 6)
                <p class="school-sub">{{ trim($school->address . ($school->phone ? ' | Phone: ' . $school->phone : ''), ' |') }}</p>
                @else
                @if($school->address)<p class="school-sub">{{ $school->address }}</p>@endif
                @if($school->phone)<p class="school-sub">Phone: {{ $school->phone }}</p>@endif
                @endif
            </td>
            <td style="width: {{ $compact ? 105 : 125 }}px;">
                <div class="month-box">{{ $monthBox }}</div>
            </td>
        </tr>
    </table>

    @if($item['onebill'])
    {{-- T369: 1Bill Invoice No. + optional consumer line (label and number both bold), below the header row, above the student info --}}
    <div class="onebill-lines">
        <div><strong>1Bill Invoice No.: {{ $item['numbers']['invoice'] ?: '-' }}</strong></div>
        @if($item['consumerLabel'])
        <div><strong>{{ $item['consumerLabel'] }}: {{ $item['numbers']['consumer'] ?: '-' }}</strong></div>
        @endif
    </div>
    @endif

    @if($v->status === 'paid')
    <div class="paid-stamp">PAID{{ $v->paid_at ? ' - ' . $v->paid_at->format('d-m-Y') : '' }}</div>
    @endif

    <table class="info-table">
        <tr>
            <td style="width: 58%;">
                <div>Name: <strong>{{ $student->full_name }}</strong></div>
                <div>Father's Name: {{ $item['father'] }}</div>
                <div>Class/Section: {{ $item['className'] }} ({{ $item['sectionName'] }})</div>
                <div>SB ID: {{ $student->id }}</div>
                <div>GR No: {{ $student->admission_no }}</div>
            </td>
            <td>
                <div>Voucher No: <strong>{{ $v->voucher_no }}</strong></div>
                <div>Issue Date: {{ $v->issue_date->format('d-m-Y') }}</div>
                <div>Due Date: <strong>{{ $v->due_date->format('d-m-Y') }}</strong></div>
                @if($item['validityDate'])
                <div>Validity Date: {{ $item['validityDate']->format('d-m-Y') }}</div>
                @endif
                @if($density < 6)
                <div>Generated by: {{ $v->createdBy->name ?? 'System' }}</div>
                @endif
                @if($v->regenerated_at)
                <div>Regenerated by: {{ $v->regeneratedBy->name ?? 'System' }} ({{ $v->regenerated_at->format('d-m-Y h:i A') }})</div>
                @endif
                {{-- old: <div class="barcode-wrap"><img src="data:image/png;base64,{{ $barcode }}" alt=""></div> (T369: QR moved to its own column, saves height) --}}
            </td>
            <td style="width: 62px;">
                <div class="barcode-wrap"><img src="data:image/png;base64,{{ $barcode }}" alt=""></div>
            </td>
        </tr>
    </table>

    <div class="bill-title">BILLING DETAIL</div>
    <table class="bill-table">
        <thead>
            <tr>
                <th>Description</th>
                <th class="amt">Amount (Rs.)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($item['heads'] as $head)
            @php
            $rowMonth = $head->period ?: $head->due_date->format('Y-m');
            $rowDate = \Carbon\Carbon::createFromFormat('Y-m-d', $rowMonth . '-01');
            @endphp
            <tr>
                <td>{{ $head->feeType->name ?? '-' }} of {{ $rowDate->format('F') }} ({{ $rowDate->format('Y') }})@if($head->feeAssignment) - {{ $head->feeAssignment->title }}@endif</td>
                <td class="amt">{{ $money($head->amount) }}</td>
            </tr>
            @empty
            <tr>
                {{-- old: <td colspan="2">No fee of this month (arrears only)</td> --}}
                <td colspan="2">No fee of this month (previous dues only)</td>
            </tr>
            @endforelse
            @if($item['headDiscount'] > 0)
            <tr>
                <td>Less: discount</td>
                <td class="amt">-{{ $money($item['headDiscount']) }}</td>
            </tr>
            @endif
            @if($item['headPaid'] > 0)
            <tr>
                <td>Less: paid / concession</td>
                <td class="amt">-{{ $money($item['headPaid']) }}</td>
            </tr>
            @endif
            @if($v->arrears > 0)
            <tr>
                {{-- old: <td>Arrears (label only) --}}
                <td>Previous Dues @if($item['arrearsLate'] > 0) (incl. late fee Rs {{ $money($item['arrearsLate']) }})@endif</td>
                <td class="amt">{{ $money($v->arrears) }}</td>
            </tr>
            @endif
        </tbody>
    </table>

    {{-- T369: due date passed on an unpaid voucher = clear "payable now" bar (stored amounts are not changed) --}}
    @if($item['overdue'])
    <div class="overdue-bar">DUE DATE PASSED ({{ $v->due_date->format('d-m-Y') }}) - PAYABLE NOW: Rs {{ $money($v->amount_after_due) }}</div>
    @endif

    <table class="sum-table">
        {{-- old: <tr class="total"> --}}
        <tr class="total {{ $item['overdue'] ? 'expired' : '' }}">
            {{-- old: <td>Total amount before due date</td> --}}
            <td>Total amount before due date{{ $item['overdue'] ? ' (expired)' : '' }}</td>
            <td class="amt">{{ $money($v->amount_before_due) }}</td>
        </tr>
        <tr>
            {{-- old: <td colspan="2">In words: {{ $item['words'] }}</td> --}}
            <td colspan="2">In words: {{ $item['overdue'] ? $item['wordsAfter'] . ' (payable now)' : $item['words'] }}</td>
        </tr>
        @if($v->late_fee > 0)
        <tr>
            <td>Late fee charges</td>
            <td class="amt">{{ $money($v->late_fee) }}</td>
        </tr>
        @endif
        <tr class="total">
            <td>Total amount after due date</td>
            <td class="amt">{{ $money($v->amount_after_due) }}</td>
        </tr>
    </table>

    @if($v->late_fee > 0 && $item['lateFeeAmount'] > 0)
    <div class="note">Late fee after the due date is Rs. {{ $money($item['lateFeeAmount']) }}</div>
    @endif

    @if($item['note'])
    <div class="note">{{ $item['note'] }}</div>
    @endif

    {{-- T369: Payment Methods (Student Fee Slip only) beside the bank / 1Bill / pay-at-office boxes --}}
    <table class="pay-row">
        <tr>
            @if($isStudent && $item['paymentMethods'])
            <td style="width: 52%; padding-right: 4px;">
                <div class="pm-title">Payment Methods</div>
                {{-- old: <div>{!! nl2br(e($item['paymentMethods'])) !!}</div> --}}
                {{-- text before the first ":" of each line is bold; every part is escaped first --}}
                @php
                $pmHtml = collect(preg_split('/\R/', (string) $item['paymentMethods']))
                    ->map(function ($line) {
                        $line = trim($line);
                        if ($line === '') {
                            return null;
                        }
                        $pos = strpos($line, ':');

                        return $pos === false ? e($line) : '<strong>' . e(substr($line, 0, $pos)) . '</strong>:' . e(substr($line, $pos + 1));
                    })
                    ->filter()
                    ->implode('<br>');
                @endphp
                <div>{!! $pmHtml !!}</div>
            </td>
            @endif
            <td>
    @if($bank && $density >= 6)
    {{-- crowded voucher: bank details on one line --}}
    <div class="box"><strong>Bank:</strong> {{ $bank->bank_name }} | Title: {{ $bank->account_title }} | Account No: {{ $bank->account_number }}@if($bank->branch_name) | Branch: {{ $bank->branch_name }}@endif</div>
    @elseif($bank)
    <div class="box">
        <strong>Bank:</strong> {{ $bank->bank_name }}<br>
        Title: {{ $bank->account_title }}<br>
        Account No: {{ $bank->account_number }}
        @if($bank->branch_name)<br>Branch: {{ $bank->branch_name }}@endif
    </div>
    {{-- old: @else (always "Pay at school office only" when no bank account) --}}
    @elseif(!$item['onebill'])
    <div class="box"><strong>Pay at school office only.</strong></div>
    @endif

    @if($item['onebill'] && $density >= 6)
    <div class="box"><strong>Pay via 1Bill:</strong> {{ $item['onebill']->onebill_bank ?: '-' }} | Biller Code: {{ $item['onebill']->onebill_biller_code ?: '-' }} | 1Bill No: <strong>{{ $v->consumer_no ?: '-' }}</strong></div>
    @elseif($item['onebill'])
    <div class="box">
        {{-- old: <strong>1Bill:</strong> bank, Biller Code, Consumer No --}}
        <strong>Pay via 1Bill:</strong> {{ $item['onebill']->onebill_bank ?: '-' }}<br>
        Biller Code: {{ $item['onebill']->onebill_biller_code ?: '-' }}<br>
        1Bill No: <strong>{{ $v->consumer_no ?: '-' }}</strong>
    </div>
    @endif
            </td>
        </tr>
    </table>

    {{-- T369: bank / wallet logos, ONE row (each cell = strip width / logo count), Student Fee Slip only --}}
    {{-- old: @if($isStudent && count($item['logos'])) (logos now only when 1Bill is enabled) --}}
    @if($isStudent && $item['onebill'] && count($item['logos']))
    <table class="logo-strip">
        <tr>
            @foreach($item['logos'] as $lg)
            {{-- old: <img ... style="width: {{ $lg['w'] }}px; height: {{ $lg['h'] }}px;"> (one fixed size) --}}
            {{-- old: logo size step $density >= 5 ? 2 : ($density >= 3 ? 1 : 0) (shrank too early); now only the last 2 steps shrink: d5 = 75%, d6 = 50% --}}
            @php $lgSize = $lg['s'][$density >= 6 ? 2 : ($density >= 5 ? 1 : 0)]; @endphp
            <td style="width: {{ round(100 / count($item['logos']), 2) }}%;"><img src="{{ $lg['src'] }}" style="width: {{ $lgSize['w'] }}px; height: {{ $lgSize['h'] }}px;" alt=""></td>
            @endforeach
        </tr>
    </table>
    @endif

    @if($queries)
    <div class="note">{{ $queries }}</div>
    @endif

    @if($density < 6)
    <div class="note">Computer generated - no signature required.</div>
    @endif
    @endif
</div>
