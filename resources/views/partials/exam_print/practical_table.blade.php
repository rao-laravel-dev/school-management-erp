{{-- T357 R2: marks table of a class that has a practical part (any subject of the exam + class). Shared by Marksheet Classic / Modern / Formal and Report Card Classic / Modern / Formal.
     Columns: Subject | Pass Marks ("40 / 10" for a practical subject) | Theory Total | Theory Obtained | Practical Total | Practical Obtained | Total | Obtained
     (+ % / Grade / Pass-Fail when $details, + Remark when $remark; Report Card Classic: Grade only). A subject without practical shows "-" in the practical cells.
     Needs: $subjects (mark rows with ->ev from ExamSchedule::evaluate), $result, $grades. Params: $tableClass, $leftClass, $details, $showGrade, $remark.
     Classes without practical never include this file, they keep the old table. --}}
@once
{{-- ep-wide = fit for the extra columns: smaller text + side padding (!important so it wins over the lv / rcf fit levels, which only change the row height here) --}}
<style>
    table.ep-wide th, table.ep-wide td { padding-left: .8mm !important; padding-right: .8mm !important; }
    table.ep-table.ep-wide th, table.ep-table.ep-wide td { font-size: 8.5pt !important; }
    .ep-page.landscape table.ep-table.ep-wide th, .ep-page.landscape table.ep-table.ep-wide td { font-size: 8pt !important; }
    .ep-page.lv2 table.ep-table.ep-wide th, .ep-page.lv2 table.ep-table.ep-wide td,
    .ep-page.lv3 table.ep-table.ep-wide th, .ep-page.lv3 table.ep-table.ep-wide td,
    .ep-page.rcf4 table.ep-table.ep-wide th, .ep-page.rcf4 table.ep-table.ep-wide td { font-size: 7.5pt !important; }
    table.marks-table.ep-wide th, table.marks-table.ep-wide td { font-size: 10.5px !important; }
    .marksheet.landscape table.marks-table.ep-wide th, .marksheet.landscape table.marks-table.ep-wide td { font-size: 10px !important; }
    .marksheet.lv2 table.marks-table.ep-wide th, .marksheet.lv2 table.marks-table.ep-wide td,
    .marksheet.lv3 table.marks-table.ep-wide th, .marksheet.lv3 table.marks-table.ep-wide td,
    .sheet.rcf3 table.marks-table.ep-wide th, .sheet.rcf3 table.marks-table.ep-wide td,
    .sheet.rcf4 table.marks-table.ep-wide th, .sheet.rcf4 table.marks-table.ep-wide td { font-size: 9.5px !important; }
</style>
@endonce
@php
    $n = fn ($v) => is_numeric($v) ? (fmod((float) $v, 1.0) == 0.0 ? (int) $v : round((float) $v, 2)) : '-';
    $sub = collect($subjects);
    $evs = $sub->map(fn ($m) => $m->ev ?? null)->filter();
    $sumTheoryMax = $evs->sum('theory_max');
    $sumTheoryGot = $evs->sum('theory_got');
    $sumPracMax = $evs->sum('practical_max');
    $sumPracGot = $evs->sum('practical_got');
    $colSpan = 8 + (!empty($details) ? 3 : 0) + (!empty($showGrade) && empty($details) ? 1 : 0) + (!empty($remark) ? 1 : 0);
    $gradeList = $grades ?? collect();
@endphp
<table class="{{ $tableClass ?? 'ep-table' }} ep-wide">
    <thead>
        <tr>
            <th class="{{ $leftClass ?? 'l' }}">Subject</th>
            <th>Pass Marks</th>
            <th>Theory Total</th>
            <th>Theory Obtained</th>
            <th>Practical Total</th>
            <th>Practical Obtained</th>
            <th>Total</th>
            <th>Obtained</th>
            @if(!empty($details))
            <th>%</th>
            <th>Grade</th>
            <th>Pass/Fail</th>
            @elseif(!empty($showGrade))
            <th>Grade</th>
            @endif
            @if(!empty($remark))
            <th>Remark</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @forelse($sub as $mark)
        @php
            $e = $mark->ev ?? null;
            $pct = ($e && $e['max'] > 0) ? round($e['obtained'] / $e['max'] * 100, 2) : null;
            $failed = $e ? $e['failed'] : null;
            $passText = ($e && $e['has_practical'])
                ? $n($mark->passing_marks ?? null) . ' / ' . $n($mark->practical_passing_marks ?? null)
                : $n($mark->passing_marks ?? null);
            $gradeText = $mark->grade_label ?? ($pct !== null ? \App\Services\PrintDesignService::gradeFor($pct, $gradeList) : '-');
        @endphp
        <tr>
            <td class="{{ $leftClass ?? 'l' }}">{{ $mark->subject->name ?? '-' }}</td>
            <td>{{ $passText }}</td>
            <td>{{ $n($mark->max_marks ?? null) }}</td>
            <td class="{{ $e && $e['theory_got'] < (float) ($mark->passing_marks ?? 0) ? 'ep-fail' : '' }}">{{ $n($mark->marks_obtained ?? null) }}</td>
            <td>{{ ($e && $e['has_practical']) ? $n($e['practical_max']) : '-' }}</td>
            <td class="{{ ($e && $e['has_practical'] && $e['practical_got'] < (float) ($mark->practical_passing_marks ?? 0)) ? 'ep-fail' : '' }}">{{ ($e && $e['has_practical']) ? $n($mark->practical_marks ?? null) : '-' }}</td>
            <td>{{ $e ? $n($e['max']) : '-' }}</td>
            <td>{{ $e ? $n($e['obtained']) : '-' }}</td>
            @if(!empty($details))
            <td>{{ $pct !== null ? $pct . '%' : '-' }}</td>
            <td>{{ $gradeText }}</td>
            <td class="{{ $failed ? 'ep-fail' : '' }}">{{ $failed === null ? '-' : ($failed ? 'Fail' : 'Pass') }}</td>
            @elseif(!empty($showGrade))
            <td>{{ $gradeText }}</td>
            @endif
            @if(!empty($remark))
            <td>{{ $loop->first ? ($result->grade->remark ?? '-') : '' }}</td>
            @endif
        </tr>
        @empty
        <tr>
            <td colspan="{{ $colSpan }}">No marks recorded.</td>
        </tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr class="totals-row">
            <td class="{{ $leftClass ?? 'l' }}"><strong>Total</strong></td>
            <td>-</td>
            <td><strong>{{ $evs->count() ? $n($sumTheoryMax) : '-' }}</strong></td>
            <td><strong>{{ $evs->count() ? $n($sumTheoryGot) : '-' }}</strong></td>
            <td><strong>{{ $evs->count() ? $n($sumPracMax) : '-' }}</strong></td>
            <td><strong>{{ $evs->count() ? $n($sumPracGot) : '-' }}</strong></td>
            <td><strong>{{ \App\Services\PrintDesignService::sheetTotal($sub, $result) ?? '-' }}</strong></td>
            <td><strong>{{ $result->obtained_marks ?? '-' }}</strong></td>
            @if(!empty($details))
            <td><strong>{{ isset($result->percentage) ? $result->percentage . '%' : '-' }}</strong></td>
            <td><strong>{{ $result->grade->grade_name ?? '-' }}</strong></td>
            <td>-</td>
            @elseif(!empty($showGrade))
            <td><strong>{{ $result->grade->grade_name ?? '-' }}</strong></td>
            @endif
            @if(!empty($remark))
            <td>-</td>
            @endif
        </tr>
    </tfoot>
</table>
