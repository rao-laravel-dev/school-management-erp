@extends($current_layout)
@section('content')

<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Fees Collection</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bx bx-home-alt"></i></a></li>
                <li class="breadcrumb-item active" aria-current="page">Student Ledger</li>
            </ol>
        </nav>
    </div>
</div>

{{-- Search: GR / Admission No, name, father name, phone, CNIC or roll no (all years, left / inactive / deleted students too) --}}
<div class="card radius-10 mb-3">
    <div class="card-header bg-transparent">
        <h5 class="mb-0 text-primary">Find student</h5>
    </div>
    <div class="card-body">
        {{-- old: Select2 <select id="student-ledger-search"> (replaced by a plain input + suggestion list) --}}
        <div class="position-relative">
            <div class="input-group input-group-sm">
                <input type="text" id="student-ledger-search" class="form-control form-control-sm {{ $student ? 'is-valid' : '' }}" autocomplete="off"
                    placeholder="Name, GR / Admission No, Father, Phone, CNIC, Roll No..."
                    value="{{ $student ? $student->admission_no . ' - ' . $student->full_name : '' }}">
                <button type="button" class="btn btn-primary btn-sm" id="student-ledger-search-btn">
                    <i class="bx bx-search"></i> Search
                </button>
            </div>
            <input type="hidden" id="student-ledger-picked" value="{{ $student ? $student->id : '' }}">
            <div class="list-group d-none" id="student-ledger-suggest"></div>
        </div>
        <small class="text-muted d-block mt-2">Type at least 2 characters: GR / Admission No, student or father name, phone, CNIC or roll no.</small>
    </div>
</div>

@if($student)
@php
// Balance below 0 = real advance payment: shown as "1,000.00 Adv" in green instead of a minus number
$fmtBal = fn($v) => $v < 0
    ? '<span class="text-success fw-bold">' . number_format(abs($v), 2) . ' Adv</span>'
    : number_format($v, 2);
$statusLabel =\App\Models\Student::STATUS_LABELS[(int) $student->status] ?? '-';
$statusClass = [0 => 'bg-secondary', 1 => 'bg-success', 2 => 'bg-warning text-dark', 3 => 'bg-info text-dark', 4 => 'badge-school-left'][(int) $student->status] ?? 'bg-secondary';
@endphp

<!-- Student header -->
<div class="card radius-10 mb-3" id="student-ledger-header">
    <div class="card-body d-flex align-items-start flex-wrap">
        <div class="me-4">
            <img src="{{ $student->photo_url }}" alt="{{ $student->first_name }}"
                style="width: 110px; height: 110px; object-fit: cover; border-radius: 12px; border: 1px solid #dee2e6; padding: 3px; background: #fff;">
        </div>
        <div class="flex-grow-1 row">
            <div class="col-md-6">
                <table class="table table-borderless mb-0">
                    <tr>
                        <td class="fw-bold ps-0 py-1" style="width: 140px;">Name</td>
                        <td class="py-1 px-3">
                            {{ $student->full_name }}
                            @if($student->trashed())
                            <span class="badge bg-danger ms-1">Deleted</span>
                            @else
                            <span class="badge {{ $statusClass }} ms-1">{{ $statusLabel }}</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-bold ps-0 py-1">GR / Admission No</td>
                        <td class="py-1 px-3">{{ $student->admission_no }}</td>
                    </tr>
                    <tr>
                        <td class="fw-bold ps-0 py-1">Father Name</td>
                        <td class="py-1 px-3">{{ $student->parent->father_name ?? '-' }}</td>
                    </tr>
                    {{-- T358: Defaulter (unpaid fees past due date, same rule as Collect Fees) / Clear --}}
                    <tr>
                        <td class="fw-bold ps-0 py-1">Fee Status</td>
                        <td class="py-1 px-3">
                            @if($header['defaulter'])
                            <span class="badge bg-danger">Defaulter</span>
                            <small class="text-danger">{{ $header['overdue_months'] }} overdue month(s), Rs. {{ number_format($header['overdue_amount'], 2) }}</small>
                            @else
                            <span class="badge bg-success">Clear</span>
                            @endif
                        </td>
                    </tr>
                </table>
            </div>
            <div class="col-md-6">
                <table class="table table-borderless mb-0">
                    <tr>
                        <td class="fw-bold ps-0 py-1" style="width: 140px;">Last Class</td>
                        <td class="py-1 px-3">{{ $enrollment ? trim(($enrollment->schoolClass->name ?? '-') . ' - ' . ($enrollment->section->name ?? '-')) : '-' }}</td>
                    </tr>
                    <tr>
                        <td class="fw-bold ps-0 py-1">Academic Year</td>
                        <td class="py-1 px-3">{{ $enrollment->academicYear->name ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td class="fw-bold ps-0 py-1">Contact No</td>
                        <td class="py-1 px-3">{{ $student->parent->father_phone ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td class="fw-bold ps-0 py-1">Admission Date</td>
                        <td class="py-1 px-3">{{ $header['admission_date'] ? $header['admission_date']->format('d-m-Y') : '-' }}</td>
                    </tr>
                    @if($header['status_label'])
                    <tr>
                        <td class="fw-bold ps-0 py-1">{{ $header['status_label'] }}</td>
                        <td class="py-1 px-3">{{ $header['status_date'] ? $header['status_date']->format('d-m-Y') : '-' }}{{ $header['status_approx'] ? ' (approx.)' : '' }}</td>
                    </tr>
                    @endif
                </table>
            </div>
        </div>
        @can('access-fee-collections')
        @if(!$student->trashed())
        <div class="ms-auto">
            <a href="{{ route('fees.collect.show', $student->id) }}" class="btn btn-success btn-sm">
                <i class="bx bx-money"></i> Collect Fee
            </a>
        </div>
        @endif
        @endcan
    </div>
</div>

<!-- Summary cards (same totals as the table footer; follow the year filter) -->
<div class="row row-cols-1 row-cols-sm-2 row-cols-xl-5 g-3 mb-3" id="student-ledger-summary">
    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-primary mb-0">
            <div class="card-body">
                <p class="mb-1 text-secondary">Total Fee</p>
                <h5 class="mb-0">Rs. {{ number_format($statement['totals']['amount'], 2) }}</h5>
            </div>
        </div>
    </div>
    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-info mb-0">
            <div class="card-body">
                <p class="mb-1 text-secondary">Discount</p>
                <h5 class="mb-0">Rs. {{ number_format($statement['totals']['discount'], 2) }}</h5>
            </div>
        </div>
    </div>
    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-success mb-0">
            <div class="card-body">
                <p class="mb-1 text-secondary">Paid</p>
                <h5 class="mb-0">Rs. {{ number_format($statement['totals']['paid'], 2) }}</h5>
            </div>
        </div>
    </div>
    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-warning mb-0">
            <div class="card-body">
                <p class="mb-1 text-secondary">Late Fee</p>
                <h5 class="mb-0">Rs. {{ number_format($statement['totals']['late'], 2) }}</h5>
                <small class="text-muted">Pending: Rs. {{ number_format($statement['totals']['late_pending'], 2) }}</small>
            </div>
        </div>
    </div>
    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-danger mb-0">
            <div class="card-body">
                <p class="mb-1 text-secondary">Balance</p>
                <h5 class="mb-0">Rs. {!! $fmtBal($statement['totals']['closing']) !!}</h5>
            </div>
        </div>
    </div>
</div>

<!-- Ledger -->
<div class="card radius-10">
    <div class="card-header bg-transparent d-flex align-items-center justify-content-between flex-wrap gap-2">
        <h5 class="mb-0 text-primary">Fee Ledger</h5>
        {{-- Round 2: Print / PDF / Excel of the same statement (keeps the selected year), on the right next to the Year select --}}
        <div class="d-flex align-items-center gap-3 flex-wrap">
        <div class="d-flex gap-1">
            <a href="{{ route('student_ledger.print', ['studentId' => $student->id, 'academic_year_id' => $yearId]) }}" target="_blank" class="btn btn-outline-secondary btn-sm" id="student-ledger-print-btn"><i class="bx bx-printer"></i> Print</a>
            <a href="{{ route('student_ledger.pdf', ['studentId' => $student->id, 'academic_year_id' => $yearId]) }}" class="btn btn-outline-danger btn-sm" id="student-ledger-pdf-btn"><i class="bx bxs-file-pdf"></i> PDF</a>
            <a href="{{ route('student_ledger.excel', ['studentId' => $student->id, 'academic_year_id' => $yearId]) }}" class="btn btn-outline-success btn-sm" id="student-ledger-excel-btn"><i class="bx bx-spreadsheet"></i> Excel</a>
        </div>
        <form method="GET" action="{{ route('student_ledger.index') }}" class="d-flex align-items-center gap-2" id="student-ledger-year-form">
            <input type="hidden" name="student_id" value="{{ $student->id }}">
            <label for="student-ledger-year" class="mb-0 fw-bold">Year</label>
            <select name="academic_year_id" id="student-ledger-year" class="form-select form-select-sm" style="width: auto;">
                <option value="">All years</option>
                @foreach($years as $year)
                <option value="{{ $year->id }}" {{ (int) $yearId === (int) $year->id ? 'selected' : '' }}>{{ $year->name }}</option>
                @endforeach
            </select>
        </form>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0" id="student-ledger-table">
                <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Due Date</th>
                        <th>Description</th>
                        <th class="text-end">Amount</th>
                        <th class="text-end">Discount</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Balance</th>
                        <th>Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    @if($statement['opening'] !== null)
                    <tr class="fw-bold">
                        <td colspan="3">Opening Balance</td>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td class="text-end">{!! $fmtBal($statement['opening']) !!}</td>
                        <td></td>
                    </tr>
                    @endif

                    @forelse($statement['rows'] as $row)
                    <tr class="{{ $row->type === 'pending_late' ? 'table-danger' : '' }} {{ $row->excluded ? 'table-secondary ledger-excluded' : '' }}">
                        <td>{{ \Carbon\Carbon::parse($row->date)->format('d-m-Y') }}</td>
                        <td>{{ $row->due_date ? \Carbon\Carbon::parse($row->due_date)->format('d-m-Y') : '' }}</td>
                        <td>
                            {{ $row->description }}
                            @if($row->excluded)
                            <span class="badge bg-secondary ms-1">Excluded</span>
                            @elseif($row->type === 'pending_late')
                            <span class="badge bg-danger ms-1">Pending</span>
                            @endif
                            @if($row->method)
                            <small class="d-block text-muted">{{ ucfirst(str_replace('_', ' ', $row->method)) }}</small>
                            @endif
                        </td>
                        <td class="text-end">{{ $row->debit > 0 || $row->amount > 0 ? number_format($row->amount, 2) : '' }}</td>
                        <td class="text-end">{{ $row->discount > 0 ? number_format($row->discount, 2) : '' }}</td>
                        <td class="text-end">{{ $row->paid > 0 ? number_format($row->paid, 2) : '' }}</td>
                        <td class="text-end">{!! $row->balance === null ? '—' : $fmtBal($row->balance) !!}</td>
                        <td>
                            @if($row->receipt_id)
                            @can('access-fee-collections')
                            <a href="{{ route('fees.collect.receipt', $row->receipt_id) }}" target="_blank" class="btn btn-outline-primary btn-sm">
                                <i class="bx bx-receipt"></i> Receipt
                            </a>
                            @endcan
                            @endif
                        </td>
                    </tr>
                    @empty
                    @if($statement['opening'] === null)
                    <tr>
                        <td colspan="8" class="text-center text-muted">No fee records found for this student.</td>
                    </tr>
                    @endif
                    @endforelse
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="3" class="text-end">Totals{{ $statement['year'] ? ' (' . $statement['year']->name . ')' : '' }}</td>
                        <td class="text-end">{{ number_format($statement['totals']['amount'], 2) }}</td>
                        <td class="text-end">{{ number_format($statement['totals']['discount'], 2) }}</td>
                        <td class="text-end">{{ number_format($statement['totals']['paid'], 2) }}</td>
                        <td class="text-end">{!! $fmtBal($statement['totals']['closing']) !!}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <small class="text-muted d-block mt-2">
            Grey rows are excluded fees (shown for history, not counted in the balance). The red row is a pending late fee (counted, same as Collect Fees).
        </small>
    </div>
</div>
@endif

@endsection

@push('styles')
<style>
    #student-ledger-suggest { position: absolute; top: 100%; left: 0; right: 0; z-index: 1050; max-height: 320px; overflow-y: auto; box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .15); }
    #student-ledger-suggest .list-group-item { cursor: pointer; }
    /* Excluded fee rows: clearly visible grey row, darker muted text (light + dark mode) */
    tr.ledger-excluded > td { color: #495057; }
    html.dark-theme tr.ledger-excluded > td { --bs-table-bg: rgb(255 255 255 / 12%); color: #c9ccd0; }
</style>
@endpush

@push('scripts')
<script>
    $(function() {
        var studentLedgerSearchUrl = @json(route('student_ledger.search'));
        var studentLedgerIndexUrl = @json(route('student_ledger.index'));

        var $box = $('#student-ledger-search');
        var $list = $('#student-ledger-suggest');
        var pickedId = $('#student-ledger-picked').val() || '';
        var results = [];
        var active = -1;
        var timer = null;
        var xhr = null;

        function openLedger(id) {
            window.location.href = studentLedgerIndexUrl + '?student_id=' + id;
        }

        function hideList() {
            $list.addClass('d-none').empty();
            active = -1;
        }

        function setActive(i) {
            var $rows = $list.find('.list-group-item');
            if (!$rows.length) {
                return;
            }
            active = (i + $rows.length) % $rows.length;
            $rows.removeClass('active').eq(active).addClass('active');
            $rows[active].scrollIntoView({ block: 'nearest' });
        }

        // Picking a student opens his / her ledger (all years)
        function pick(item) {
            pickedId = item.id;
            $('#student-ledger-picked').val(item.id);
            $box.val(item.text).removeClass('is-invalid').addClass('is-valid');
            hideList();
            openLedger(item.id);
        }

        function render() {
            $list.empty();
            if (!results.length) {
                hideList();
                return;
            }
            $.each(results, function(i, item) {
                var $row = $('<a class="list-group-item list-group-item-action"></a>').attr('href', 'javascript:;').text(item.text);
                if (item.deleted) {
                    $row.append($('<span class="badge bg-danger ms-2"></span>').text('Deleted'));
                }
                $row.on('mousedown', function(e) {
                    e.preventDefault(); // keep focus, so blur does not hide the list before the click
                    pick(item);
                });
                $list.append($row);
            });
            $list.removeClass('d-none');
            setActive(0);
        }

        // Debounced lookup (2+ chars), callback gets the results
        function lookup(q, done) {
            if (xhr) {
                xhr.abort();
                xhr = null;
            }
            xhr = $.getJSON(studentLedgerSearchUrl, { q: q }).done(function(res) {
                if (q !== $.trim($box.val())) {
                    return; // stale response
                }
                results = res.results || [];
                done();
            }).fail(function(x, status) {
                if (status !== 'abort') {
                    toastr.error('Search failed. Please try again.');
                }
            });
        }

        $box.on('input', function() {
            // typing again = nothing picked any more
            pickedId = '';
            $('#student-ledger-picked').val('');
            $box.removeClass('is-valid is-invalid');
            clearTimeout(timer);
            var q = $.trim($box.val());
            if (q.length < 2) {
                results = [];
                hideList();
                return;
            }
            timer = setTimeout(function() {
                lookup(q, render);
            }, 300);
        });

        $box.on('keydown', function(e) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                setActive(active + 1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                setActive(active - 1);
            } else if (e.key === 'Escape') {
                hideList();
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (active > -1 && results[active] && !$list.hasClass('d-none')) {
                    pick(results[active]);
                } else {
                    $('#student-ledger-search-btn').trigger('click');
                }
            }
        });

        $box.on('blur', function() {
            setTimeout(hideList, 150);
        });

        // Search button: open the picked student; else look up what is typed
        $('#student-ledger-search-btn').on('click', function() {
            if (pickedId) {
                openLedger(pickedId);
                return;
            }
            var q = $.trim($box.val());
            if (q.length < 2) {
                $box.addClass('is-invalid');
                toastr.error('Type at least 2 characters and pick a student.');
                return;
            }
            clearTimeout(timer);
            lookup(q, function() {
                if (!results.length) {
                    $box.addClass('is-invalid');
                    toastr.error('No student found.');
                    hideList();
                } else if (results.length === 1) {
                    pick(results[0]);
                } else {
                    $box.addClass('is-invalid');
                    toastr.error('Pick a student from the list.');
                    render();
                }
            });
        });

        // Year change reloads the same student with that year
        $('#student-ledger-year').on('change', function() {
            $('#student-ledger-year-form').submit();
        });
    });
</script>
@endpush
