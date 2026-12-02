{{-- Concessions print page: A4 landscape, standalone, same style as the Fee Defaulters print. $rows, $totals, $filterText, $siteSetting --}}
@php
    // Shared header partial needs these (same shape as the Fee Defaulters print): all switches ON, no template images
    $branding = \App\Services\PrintDesignService::branding($siteSetting, (object) ['show_school_logo' => true, 'show_head_signature' => true, 'show_stamp' => true, 'primary_color' => null, 'accent_color' => null]);
    $template = (object) ['header_image' => null, 'left_logo' => null, 'right_logo' => null, 'left_sign' => null, 'middle_sign' => null, 'right_sign' => null, 'show_parent_sign' => false, 'show_head_signature' => true];
    $statusText = ['active' => 'Active', 'policy_off' => 'Policy off', 'removed' => 'Removed'];
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Concessions Report</title>
    <link rel="icon" href="{{ $siteSetting->icon_url ?: asset('backend/assets/images/favicon-32x32.png') }}" />
    @include('partials.exam_print.base')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 20px; background: #eee; font-family: Arial, sans-serif; font-size: 10pt; color: #222; }
        .cn-page { width: 281mm; margin: 0 auto; background: #fff; padding: 6mm; box-shadow: 0 2px 10px rgba(0, 0, 0, .25); }
        .cn-toolbar { width: 281mm; margin: 0 auto 10px; text-align: right; }
        .cn-toolbar button { padding: 6px 16px; font-size: 14px; border: 1px solid #1e3a5f; border-radius: 4px; background: #1e3a5f; color: #fff; cursor: pointer; }
        .cn-head { text-align: center; border-bottom: .5mm solid #1e3a5f; padding-bottom: 3mm; margin-bottom: 3mm; }
        .cn-title { text-align: center; font-size: 12pt; font-weight: bold; margin: 2mm 0 1mm; }
        .cn-filter { text-align: center; font-size: 9pt; color: #444; margin-bottom: 2mm; }
        .cn-summary { text-align: center; font-size: 9.5pt; margin-bottom: 3mm; }
        table { width: 100%; border-collapse: collapse; }
        .cn-table th, .cn-table td { border: .3mm solid #666; padding: 1.1mm 1.5mm; font-size: 8.5pt; vertical-align: top; }
        .cn-table th { background: #e9ecef; text-align: left; }
        .cn-table thead { display: table-header-group; }
        .cn-table tr { page-break-inside: avoid; }
        .cn-r { text-align: right; }
        .cn-foot { text-align: center; font-size: 8.5pt; color: #555; margin-top: 4mm; }
        @media print {
            @page { size: A4 landscape; margin: 8mm; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            body { background: #fff !important; padding: 0; }
            .cn-page { width: auto; box-shadow: none; padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>

<body>
    <div class="cn-toolbar no-print">
        <button type="button" onclick="window.print()">Print</button>
    </div>

    <div class="cn-page" id="concessions-print">
        <div class="cn-head">
            @include('partials.exam_print.brand_header', ['lines' => []])
        </div>

        <div class="cn-title">Concessions Report</div>
        <div class="cn-filter">{{ $filterText }}</div>
        <div class="cn-summary">
            <strong>Students:</strong> {{ number_format($totals['students']) }} &nbsp;|&nbsp;
            <strong>Total concession given:</strong> Rs. {{ number_format($totals['given'], 2) }}
        </div>

        <table class="cn-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Admission No</th>
                    <th>Student</th>
                    <th>Class / Section</th>
                    <th>Policy / Type</th>
                    <th>Value</th>
                    <th class="cn-r">Monthly</th>
                    <th class="cn-r">Months</th>
                    <th class="cn-r">Given in Session</th>
                    <th class="cn-r">Waived at Collection</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $i => $r)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $r['admission_no'] }}</td>
                    <td>{{ $r['name'] }}</td>
                    <td>{{ $r['class_section'] }}</td>
                    <td>
                        @forelse($r['policies'] as $p)
                        <div>{{ $p['name'] }} ({{ $p['type'] }}){{ $p['active'] ? '' : ' - off' }}</div>
                        @empty
                        -
                        @endforelse
                    </td>
                    <td>
                        @forelse($r['policies'] as $p)
                        <div>{{ $p['value'] }}</div>
                        @empty
                        -
                        @endforelse
                    </td>
                    <td class="cn-r">{{ $r['monthly'] }}</td>
                    <td class="cn-r">{{ $r['months'] }}</td>
                    <td class="cn-r"><strong>{{ $r['given'] }}</strong></td>
                    <td class="cn-r">{{ $r['waived'] }}</td>
                    <td>{{ $statusText[$r['status']] }}</td>
                </tr>
                @empty
                <tr><td colspan="11" style="text-align: center;">No concessions found for this filter.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr style="font-weight: bold; background: #e9ecef;">
                    <td colspan="8" class="cn-r">Totals ({{ number_format($totals['students']) }} students)</td>
                    <td class="cn-r">{{ number_format($totals['given'], 2) }}</td>
                    <td class="cn-r">{{ number_format($totals['waived'], 2) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>

        <div class="cn-foot">Given = discount saved on the student's fee rows in the whole session (excluded rows not counted). Value shows today's policy setting.</div>
        <div class="cn-foot">Computer generated statement, no signature required.</div>
        <div class="cn-foot">Printed on: {{ now()->format('d-m-Y') }}</div>
    </div>

    {{-- School name stays on ONE line: font shrinks (min 12pt) until it fits, same as the Fee Defaulters print --}}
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
        // No auto window.print() on load: it froze the opener tab while the dialog was open. The Print button at the top prints.
    </script>
</body>

</html>
