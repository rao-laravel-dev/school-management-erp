<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 8mm;
        }

        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 9px;
            color: #000;
            margin: 0;
        }

        .page-break {
            page-break-after: always;
        }

        .cut-line {
            border-top: 1px dashed #666;
            text-align: center;
            font-size: 7px;
            color: #000;
            /* old: margin: 16px 0; (T369: smaller so two / three copies fit one A4 page) */
            margin: 6px 0;
            padding-top: 2px;
        }

        .copies-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .copies-table>tbody>tr>td {
            vertical-align: top;
            padding: 0 3px;
        }

        .copy-box {
            border: 1px solid #999;
            padding: 6px;
            page-break-inside: avoid;
        }

        .head-wrap,
        .info-table,
        .bill-table,
        .sum-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 4px;
        }

        .head-wrap td {
            vertical-align: top;
        }

        .head-wrap img.logo {
            /* old: height: 34px; (T369 +20%, then +10%: 45 px) */
            height: 45px;
        }

        .school-name {
            font-size: 12px;
            font-weight: bold;
            margin: 0;
        }

        .school-sub {
            font-size: 7px;
            color: #000;
            margin: 1px 0 0;
        }

        .month-box {
            border: 1px solid #333;
            text-align: center;
            font-weight: bold;
            font-size: 10px;
            padding: 3px;
        }

        .copy-label {
            text-align: center;
            font-weight: bold;
            font-size: 9px;
            background: #000;
            color: #fff;
            padding: 3px;
            margin-bottom: 4px;
        }

        .barcode-wrap {
            text-align: center;
            margin-top: 2px;
        }

        .barcode-wrap img {
            height: 62px;
            width: 62px;
        }

        .info-table td {
            padding: 1px 0;
            vertical-align: top;
        }

        .bill-title {
            font-weight: bold;
            text-align: center;
            background: #f2f2f2;
            border: 1px solid #999;
            padding: 2px;
            margin-bottom: 0;
        }

        .bill-table th,
        .bill-table td {
            border: 1px solid #ccc;
            padding: 2px 3px;
            text-align: left;
            word-wrap: break-word;
        }

        .bill-table th {
            background: #f7f7f7;
        }

        .bill-table .amt,
        .sum-table .amt {
            text-align: right;
            width: 30%;
        }

        .sum-table td {
            padding: 1.5px 3px;
        }

        .sum-table tr.total td {
            font-weight: bold;
            border-top: 1px solid #999;
        }

        .box {
            border: 1px solid #bbb;
            padding: 3px;
            margin-bottom: 4px;
            font-size: 7.5px;
        }

        .note {
            font-size: 7px;
            color: #000;
            margin-top: 3px;
        }

        .paid-stamp {
            text-align: center;
            font-weight: bold;
            font-size: 11px;
            color: #198754;
            border: 1px solid #198754;
            padding: 2px;
            margin-bottom: 4px;
        }

        /* Compact copies (School / Bank) */
        /* old: .compact { font-size: 7px; } .compact .school-name { 9px } .compact .month-box { 8px } .compact .barcode-wrap img { 44px } .compact .box / .note / .school-sub { 6.5px } */
        .compact {
            font-size: 8.5px;
        }

        .compact .school-name {
            font-size: 11px;
        }

        .compact .month-box {
            font-size: 9px;
            padding: 2px;
        }

        .compact .head-wrap img.logo {
            /* old: height: 24px; (+20%, then +10%: 32 px) */
            height: 32px;
        }

        .compact .barcode-wrap img {
            height: 44px;
            width: 44px;
        }

        .compact .box,
        .compact .note,
        .compact .school-sub {
            font-size: 8px;
        }

        /* T369: fixed copy heights (content height; box padding + border add about 3 mm) so every voucher stays on ONE A4 page.
           2 copies: 2 x 133 mm. 3 copies: 137 + 2 x 63 mm. Content past the height is clipped, never pushed to page 2. */
        .copy-box {
            overflow: hidden;
            /* old: page-break-inside: avoid (still set above); fixed height + overflow hidden now guards the page instead */
            page-break-inside: auto;
        }

        .h-full2 {
            height: 130mm;
        }

        .h-student3 {
            height: 131mm;
        }

        .h-compact3 {
            height: 61mm;
        }

        /* compact copies: tighter spacing so 1Bill lines + due date bar + bank line still fit */
        .compact .copy-label {
            padding: 2px;
            margin-bottom: 3px;
        }

        .compact .head-wrap,
        .compact .info-table,
        .compact .sum-table {
            margin-bottom: 2px;
        }

        .compact .onebill-lines {
            font-size: 9px;
            margin-bottom: 2px;
        }

        .compact .overdue-bar {
            padding: 1px;
            margin: 2px 0;
        }

        .compact .sum-table td {
            padding: 1px 3px;
        }

        .dense {
            font-size: 8.5px;
        }

        .dense .bill-table th,
        .dense .bill-table td {
            padding: 1px 3px;
        }

        /* T369 density steps (full copies; compact copies have their own fixed look). d1 = the default sizes above. */
        .d0 {
            font-size: 10.5px;
        }

        .d0 .school-name {
            font-size: 14px;
        }

        .d0 .school-sub,
        .d0 .note {
            font-size: 8.5px;
        }

        .d0 .box {
            font-size: 9px;
            padding: 4px;
            margin-bottom: 5px;
        }

        .d0 .month-box {
            font-size: 11px;
            padding: 4px;
        }

        .d0 .copy-label {
            padding: 4px;
            margin-bottom: 6px;
        }

        .d0 .head-wrap img.logo {
            /* old: height: 40px; (+20%, then +10%: 53 px); full copies keep one fixed logo size (45px, same as d2) */
            height: 45px;
        }

        .d0 .head-wrap,
        .d0 .info-table,
        .d0 .bill-table,
        .d0 .sum-table {
            margin-bottom: 7px;
        }

        .d0 .info-table td {
            padding: 2px 0;
        }

        .d0 .bill-table th,
        .d0 .bill-table td {
            padding: 4px 4px;
        }

        .d0 .sum-table td {
            padding: 3px 3px;
        }

        .d0 .overdue-bar {
            padding: 5px;
            margin: 6px 0;
        }

        .d0 .logo-strip {
            margin: 8px 0;
        }

        .d0 .pay-row {
            margin-bottom: 8px;
        }

        .d0 .onebill-lines {
            font-size: 11.5px;
            margin-bottom: 6px;
        }

        /* d1 = roomy, a step between d0 and the default d2 */
        .d1 {
            font-size: 9.8px;
        }

        .d1 .school-name {
            font-size: 13px;
        }

        .d1 .school-sub,
        .d1 .note {
            font-size: 7.8px;
        }

        .d1 .box {
            font-size: 8.2px;
            padding: 3px;
            margin-bottom: 4px;
        }

        .d1 .month-box {
            font-size: 10.5px;
            padding: 3.5px;
        }

        .d1 .copy-label {
            padding: 3.5px;
            margin-bottom: 5px;
        }

        .d1 .head-wrap,
        .d1 .info-table,
        .d1 .bill-table,
        .d1 .sum-table {
            margin-bottom: 5px;
        }

        .d1 .bill-table th,
        .d1 .bill-table td {
            padding: 2.5px 4px;
        }

        .d1 .sum-table td {
            padding: 2px 3px;
        }

        .d1 .overdue-bar {
            padding: 3px;
            margin: 4px 0;
        }

        .d1 .logo-strip {
            margin: 5px 0;
        }

        .d1 .pay-row {
            margin-bottom: 5px;
        }

        .d1 .onebill-lines {
            font-size: 10.8px;
            margin-bottom: 4px;
        }

        /* d2 = the normal step: same font as the default, only a little more spacing to use the blank bottom of the copy (about +6 mm).
           Its upper limit in $densityLimits is lowered (125 -> 120) so the extra spacing never clips the copy. */
        .d2 .head-wrap,
        .d2 .info-table,
        .d2 .bill-table,
        .d2 .sum-table {
            margin-bottom: 6px;
        }

        .d2 .info-table td {
            padding: 1.5px 0;
        }

        .d2 .bill-table th,
        .d2 .bill-table td {
            padding: 3px 3px;
        }

        .d2 .sum-table td {
            padding: 2px 3px;
        }

        .d2 .logo-strip {
            margin: 5px 0;
        }

        .d2 .pay-row {
            margin-bottom: 5px;
        }

        .d3 {
            font-size: 8.5px;
        }

        .d3 .bill-table th,
        .d3 .bill-table td,
        .d3 .sum-table td {
            padding: 1px 3px;
        }

        .d3 .box,
        .d3 .note,
        .d3 .school-sub {
            font-size: 7.5px;
        }

        .d3 .onebill-lines {
            font-size: 9.5px;
        }

        .d3 .barcode-wrap img {
            height: 54px;
            width: 54px;
        }

        .d4 {
            font-size: 8px;
        }

        .d4 .school-name {
            font-size: 11px;
        }

        .d4 .bill-table th,
        .d4 .bill-table td,
        .d4 .sum-table td {
            padding: 0.5px 3px;
        }

        .d4 .box,
        .d4 .note,
        .d4 .school-sub {
            font-size: 7px;
            padding: 2px;
            margin-bottom: 2px;
        }

        .d4 .onebill-lines {
            font-size: 9px;
            margin-bottom: 2px;
        }

        .d4 .barcode-wrap img {
            height: 46px;
            width: 46px;
        }

        .d4 .head-wrap img.logo,
        .d5 .head-wrap img.logo {
            /* old: height: 26px; (+20%, then +10%: 34 px); full copies keep one fixed logo size (45px, same as d2) */
            height: 45px;
        }

        .d4 .copy-label,
        .d5 .copy-label {
            padding: 2px;
            margin-bottom: 2px;
        }

        .d4 .overdue-bar,
        .d5 .overdue-bar {
            padding: 1px;
            margin: 2px 0;
        }

        .d4 .head-wrap,
        .d4 .info-table,
        .d4 .bill-table,
        .d4 .sum-table,
        .d4 .pay-row,
        .d4 .logo-strip,
        .d5 .head-wrap,
        .d5 .info-table,
        .d5 .bill-table,
        .d5 .sum-table,
        .d5 .pay-row,
        .d5 .logo-strip {
            margin-bottom: 2px;
            margin-top: 1px;
        }

        .d5 {
            font-size: 7.5px;
        }

        .d5 .school-name {
            font-size: 10px;
        }

        .d5 .bill-table th,
        .d5 .bill-table td,
        .d5 .sum-table td {
            padding: 0 3px;
        }

        .d5 .box,
        .d5 .note,
        .d5 .school-sub {
            font-size: 6.5px;
            padding: 1px 2px;
            margin-bottom: 1px;
        }

        .d5 .onebill-lines {
            font-size: 8.5px;
            margin-bottom: 1px;
        }

        .d5 .barcode-wrap img {
            height: 40px;
            width: 40px;
        }

        /* d6 = most crowded voucher: smallest sizes; address + phone on one line, "Generated by" and the closing note are left out
           (see voucher_copy). Money lines, Payment Methods, logos and the QR stay. */
        .d6 {
            font-size: 7px;
        }

        .d6 .school-name {
            font-size: 10px;
        }

        .d6 .month-box {
            font-size: 8.5px;
            padding: 2px;
        }

        .d6 .head-wrap img.logo {
            /* old: height: 22px; (+20%, then +10%: 29 px); full copies keep one fixed logo size (45px, same as d2) */
            height: 45px;
        }

        .d6 .bill-table th,
        .d6 .bill-table td,
        .d6 .sum-table td {
            padding: 0 3px;
        }

        .d6 .info-table td {
            padding: 0;
        }

        .d6 .box,
        .d6 .note,
        .d6 .school-sub {
            font-size: 6.5px;
            padding: 1px 2px;
            margin: 0 0 1px;
        }

        .d6 .onebill-lines {
            font-size: 8px;
            margin-bottom: 1px;
        }

        .d6 .barcode-wrap img {
            height: 36px;
            width: 36px;
        }

        .d6 .copy-label {
            padding: 1px;
            margin-bottom: 1px;
        }

        .d6 .overdue-bar {
            padding: 0;
            margin: 1px 0;
        }

        .d6 .head-wrap,
        .d6 .info-table,
        .d6 .bill-table,
        .d6 .sum-table,
        .d6 .pay-row,
        .d6 .logo-strip {
            margin-bottom: 1px;
            margin-top: 0;
        }

        .onebill-lines {
            margin-bottom: 3px;
            font-size: 10px;
        }

        .onebill-lines div {
            padding: 0.5px 0;
        }

        .overdue-bar {
            border: 1.5px solid #c00;
            color: #c00;
            font-weight: bold;
            text-align: center;
            padding: 2px;
            margin: 3px 0;
        }

        .expired {
            color: #777;
        }

        .pay-row {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 3px;
        }

        .pay-row td {
            vertical-align: top;
        }

        .pm-title {
            font-weight: bold;
        }

        .logo-strip {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 3px 0;
        }

        .logo-strip td {
            text-align: center;
            vertical-align: middle;
            padding: 0 2px;
        }
    </style>
</head>

<body>
    @php
    $money = fn($x) => number_format((float) $x, floor((float) $x) == (float) $x ? 0 : 2);
    @endphp

    @foreach($items as $item)
    @php
    $v = $item['voucher'];
    $bank = $v->bankAccount;
    $barcode = DNS2D::getBarcodePNG((string) $v->voucher_no, 'QRCODE', 4, 4);
    $lowerCopies = $bank ? ['SCHOOL COPY', 'BANK COPY'] : ['SCHOOL COPY'];

    // T369: density step of this voucher (same for its full copies) from the real content size, so it always stays on ONE page.
    // 0 = roomy (fills the half page), 1 = normal, 2..4 = smaller font / padding / QR step by step. Money lines are never hidden.
    $pm = trim((string) $item['paymentMethods']);
    $pmLines = $pm === '' ? 0 : collect(preg_split('/\R/', $pm))->filter(fn($l) => trim($l) !== '')->sum(fn($l) => (int) ceil(mb_strlen(trim($l)) / 85)); // about 85 characters per line in the Payment Methods column (old: / 55)
    // Estimated content height in mm at the default step d2 (measured with dompdf: base 91.7 mm, then per feature)
    $extraRows = ($item['headDiscount'] > 0 ? 1 : 0) + ($item['headPaid'] > 0 ? 1 : 0) + ($v->arrears > 0 ? 1 : 0) + ($v->late_fee > 0 ? 1 : 0);
    $score = 93.2 // old: 91.7 (school logo +20%)
        + 5.0 * max(0, max(1, $item['heads']->count()) - 1)
        + 4.9 * $extraRows
        + 2.8 * $pmLines
        // old: + (count($item['logos']) ? 8.5 : 0) (logo strip prints only when 1Bill is enabled)
        + ($item['onebill'] && count($item['logos']) ? 9.5 : 0) // old: 8.5 (logo strip +10%)
        + ($item['overdue'] ? 6.3 : 0)
        + ($item['onebill'] ? 11.2 + ($item['consumerLabel'] ? 3.2 : 0) : 0)
        // old: + ($bank ? 8 + ($item['onebill'] ? 4 : 0) : 0) (measured: the bank box adds 0 mm beside a long Payment Methods column, about 9 mm under the 1Bill box, 13 mm in the max case)
        + ($bank ? 4 + ($item['onebill'] ? 9 : 0) : 0)
        + ($item['note'] ? 3.2 : 0) + ($v->regenerated_at ? 3.2 : 0);
    // Largest font step whose estimated height fits the copy (d0 = roomy ... d2 = default ... d5 = tight), above the last = d6
    // old: $densityLimits = [96, 114, 125, 131, 138, 154]; (then [96, 114, 120, 131, 138, 154]: too conservative, 1Bill ON vouchers dropped to d5 with ~15-25% blank)
    // Recalibrated 29-11-2026 from measured dompdf heights: a step fits when score x (height ratio of that step to d2) <= about 126 mm
    // (box content 130 mm + about 3 mm border / padding, minus a safety margin for estimate error). Ratios to d2: d0 1.21, d1 1.05, d3 0.91, d4 0.87, d5 0.78, d6 0.65.
    $densityLimits = [104, 120, 126, 138, 145, 162];
    $density = 6;
    foreach ($densityLimits as $i => $limit) {
        if ($score <= $limit) {
            $density = $i;
            break;
        }
    }
    @endphp

    <div class="{{ $loop->last ? '' : 'page-break' }}">
        {{-- T369: bank set = 3 copies (Student full + School / Bank compact, stacked); no bank = 2 equal full copies --}}
        @include('admin.fee_voucher.voucher_copy', ['copyLabel' => 'STUDENT FEE SLIP', 'compact' => false, 'sizeClass' => $bank ? 'h-student3' : 'h-full2', 'density' => $density])

        {{-- old: side by side lower copies
        <div class="cut-line">- - - - - - - - cut here - - - - - - - -</div>

        <table class="copies-table">
            <tr>
                @foreach($lowerCopies as $copyLabel)
                <td style="width: {{ round(100 / count($lowerCopies), 2) }}%;">
                    @include('admin.fee_voucher.voucher_copy', ['copyLabel' => $copyLabel, 'compact' => true])
                </td>
                @endforeach
            </tr>
        </table>
        --}}
        @foreach($lowerCopies as $copyLabel)
        <div class="cut-line">- - - - - - - - cut here - - - - - - - -</div>
        @include('admin.fee_voucher.voucher_copy', ['copyLabel' => $copyLabel, 'compact' => (bool) $bank, 'sizeClass' => $bank ? 'h-compact3' : 'h-full2', 'density' => $density])
        @endforeach
    </div>
    @endforeach
</body>

</html>
