@extends($current_layout)
@section('content')

@php
    $query = request()->query();
@endphp

<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Fees Collection</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bx bx-home-alt"></i></a></li>
                <li class="breadcrumb-item active" aria-current="page">Fee Defaulters</li>
            </ol>
        </nav>
    </div>
</div>

{{-- Filters --}}
<div class="card radius-10 mb-3">
    <div class="card-header bg-transparent">
        <h5 class="mb-0 text-primary">Fee Defaulters</h5>
    </div>
    <div class="card-body">
        <form method="GET" action="{{ route('fee_defaulters.index') }}" id="feeDefaulterForm">
            <div class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label mb-1" for="feeDefaulterYear">Academic Year</label>
                    <select name="academic_year_id" id="feeDefaulterYear" class="form-select form-select-sm">
                        @foreach($years as $y)
                        <option value="{{ $y->id }}" {{ (int) $filters['academic_year_id'] === (int) $y->id ? 'selected' : '' }}>{{ $y->name }}{{ $y->is_current ? ' (Current)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1" for="feeDefaulterClass">Class</label>
                    <select name="class_id" id="feeDefaulterClass" class="form-select form-select-sm">
                        <option value="">Whole school</option>
                        @foreach($schoolClasses as $c)
                        <option value="{{ $c->id }}" {{ (int) $filters['class_id'] === (int) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1" for="feeDefaulterSection">Section</label>
                    <select name="section_id" id="feeDefaulterSection" class="form-select form-select-sm">
                        <option value="">All sections</option>
                        @foreach($sections as $s)
                        <option value="{{ $s->id }}" {{ (int) $filters['section_id'] === (int) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1" for="feeDefaulterMonth">Month</label>
                    <select name="month" id="feeDefaulterMonth" class="form-select form-select-sm">
                        <option value="">All overdue till today</option>
                        @foreach($months as $value => $label)
                        <option value="{{ $value }}" {{ $filters['month'] === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1" for="feeDefaulterStatus">Student Status</label>
                    <select name="status" id="feeDefaulterStatus" class="form-select form-select-sm">
                        <option value="active_left" {{ $filters['status'] === 'active_left' ? 'selected' : '' }}>Active + School Left</option>
                        <option value="active" {{ $filters['status'] === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="left" {{ $filters['status'] === 'left' ? 'selected' : '' }}>School Left</option>
                        <option value="inactive" {{ $filters['status'] === 'inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </div>
                {{-- Filters apply on change; Search stays as a fallback, Reset (red) loads the clean URL = defaults --}}
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill" id="feeDefaulterSearchBtn"><i class="bx bx-search"></i> Search</button>
                    <a href="{{ route('fee_defaulters.index') }}" class="btn btn-danger btn-sm flex-fill" id="feeDefaulterResetBtn"><i class="bx bx-reset"></i> Reset</a>
                </div>
            </div>
        </form>
        <small class="text-muted d-block mt-2">
            Overdue = unpaid / partial fees with a due date before today, plus pending late fee (same as the Previous Dues badge and the Student Ledger Defaulter badge).
            With a month selected, only that month's dues are listed.
        </small>
    </div>
</div>

{{-- Summary cards: same stat card as the dashboards (<x-dashboard-stat> + ApexCharts sparkline), one per row on mobile --}}
<div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 gy-4 mb-3">
    <x-dashboard-stat title="Total Defaulters" :value="number_format($cards['defaulters'])" icon="bx bx-user-x" color="danger" spark-id="fd-spark-count">
        <small class="text-secondary">Students with overdue fees</small>
    </x-dashboard-stat>
    <x-dashboard-stat title="Total Outstanding" :value="'Rs ' . number_format($cards['outstanding'], 2)" icon="bx bx-wallet" color="warning" spark-id="fd-spark-outstanding">
        <small class="text-secondary">Incl. late fee</small>
    </x-dashboard-stat>
    <x-dashboard-stat :title="'Unpaid ' . $cards['unpaid_month']" :value="'Rs ' . number_format($cards['unpaid_amount'], 2)" icon="bx bx-calendar-exclamation" color="primary" spark-id="fd-spark-unpaid">
        <small class="text-secondary">{{ number_format($cards['unpaid_students']) }} student(s)</small>
    </x-dashboard-stat>
    <x-dashboard-stat title="Overdue More Than 1 Month" :value="number_format($cards['over_one_month'])" icon="bx bx-time-five" color="info" spark-id="fd-spark-months">
        <small class="text-secondary">2 or more months due</small>
    </x-dashboard-stat>
</div>

{{-- old: plain coloured summary boxes (replaced by the stat cards above)
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="card radius-10 border-0 h-100" style="background: #ffebee;">
            <div class="card-body">
                <p class="mb-1 text-muted small">Total Defaulters</p>
                <h4 class="mb-0 text-danger" id="feeDefaulterCardCount">{{ number_format($cards['defaulters']) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card radius-10 border-0 h-100" style="background: #fff3e0;">
            <div class="card-body">
                <p class="mb-1 text-muted small">Total Outstanding (incl. late fee)</p>
                <h4 class="mb-0 text-warning" id="feeDefaulterCardOutstanding">Rs {{ number_format($cards['outstanding'], 2) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card radius-10 border-0 h-100" style="background: #e3f2fd;">
            <div class="card-body">
                <p class="mb-1 text-muted small">Unpaid {{ $cards['unpaid_month'] }}</p>
                <h4 class="mb-0 text-primary" id="feeDefaulterCardUnpaid">Rs {{ number_format($cards['unpaid_amount'], 2) }}</h4>
                <small class="text-muted">{{ number_format($cards['unpaid_students']) }} student(s)</small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card radius-10 border-0 h-100" style="background: #f3e5f5;">
            <div class="card-body">
                <p class="mb-1 text-muted small">Overdue More Than 1 Month</p>
                <h4 class="mb-0" style="color: #7b1fa2;" id="feeDefaulterCardOver">{{ number_format($cards['over_one_month']) }}</h4>
            </div>
        </div>
    </div>
</div>
--}}

{{-- List --}}
<div class="card radius-10">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="mb-0">Defaulters List</h5>
            <small class="text-muted">{{ $filterText }}</small>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('fee_defaulters.print', $query) }}" target="_blank" class="btn btn-outline-primary btn-sm" id="feeDefaulterPrintBtn"><i class="bx bx-printer"></i> Print</a>
            <a href="{{ route('fee_defaulters.pdf', $query) }}" class="btn btn-outline-danger btn-sm" id="feeDefaulterPdfBtn"><i class="bx bxs-file-pdf"></i> PDF</a>
            <a href="{{ route('fee_defaulters.excel', $query) }}" class="btn btn-outline-success btn-sm" id="feeDefaulterExcelBtn"><i class="bx bx-spreadsheet"></i> Excel</a>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped table-bordered align-middle" id="feeDefaulterTable" style="width: 100%;">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Photo</th>
                        <th>Student</th>
                        <th>Roll No</th>
                        <th>Class / Section</th>
                        <th>Months Due</th>
                        <th class="text-end">Amount Due</th>
                        <th class="text-end">Late Fee</th>
                        <th class="text-end">Total</th>
                        <th>Last Payment</th>
                        <th>Parent Phone</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $i => $r)
                    <tr class="fee-defaulter-row">
                        <td>{{ $i + 1 }}</td>
                        <td><img src="{{ $r['photo_url'] }}" alt="" loading="lazy" style="width: 38px; height: 38px; object-fit: cover; border-radius: 50%;"></td>
                        <td>
                            <div class="fw-bold">{{ $r['name'] }}</div>
                            <small class="text-muted">{{ $r['admission_no'] }}</small>
                        </td>
                        <td data-order="{{ (int) $r['roll_no'] }}">{{ $r['roll_no'] }}</td>
                        <td>{{ $r['class_section'] }}</td>
                        <td data-order="{{ $r['months'] }}">
                            <span class="badge {{ $r['months'] > 1 ? 'bg-danger' : 'bg-warning text-dark' }}">{{ $r['months'] }}</span>
                            <small class="d-block text-muted">{{ $r['month_text'] }}</small>
                        </td>
                        <td class="text-end" data-order="{{ $r['balance'] }}">{{ number_format($r['balance'], 2) }}</td>
                        <td class="text-end" data-order="{{ $r['late_fee'] }}">{{ number_format($r['late_fee'], 2) }}</td>
                        <td class="text-end fw-bold" data-order="{{ $r['total'] }}">{{ number_format($r['total'], 2) }}</td>
                        <td data-order="{{ $r['last_payment'] ? $r['last_payment']->format('Y-m-d') : '' }}">{{ $r['last_payment'] ? $r['last_payment']->format('d-m-Y') : '-' }}</td>
                        <td>{{ $r['phone'] ?: '-' }}</td>
                        <td class="text-nowrap">
                            @can('access-student-ledger')
                            <a href="{{ route('student_ledger.index', ['student_id' => $r['id']]) }}" class="btn btn-outline-secondary btn-sm" title="Student Ledger"><i class="bx bx-book-content"></i> Ledger</a>
                            @endcan
                            @can('access-fee-collections')
                            <a href="{{ route('fees.collect.show', $r['id']) }}" class="btn btn-outline-success btn-sm" title="Collect Fee"><i class="bx bx-money"></i> Collect</a>
                            @endcan
                        </td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="fw-bold">
                        <td colspan="6" class="text-end">Totals ({{ count($rows) }} students)</td>
                        <td class="text-end">{{ number_format($totals['balance'], 2) }}</td>
                        <td class="text-end">{{ number_format($totals['late_fee'], 2) }}</td>
                        <td class="text-end">{{ number_format($totals['total'], 2) }}</td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

@endsection

@push('scripts')
{{-- ApexCharts is already loaded by the admin layout; the staff portal layouts load it per page --}}
@if($current_layout !== 'admin.layout.app')
<script src="{{ asset('backend/assets/plugins/apexcharts-bundle/js/apexcharts.min.js') }}"></script>
@endif
@include('partials.dashboard_sparkline')
<script>
    $(function() {
        // Stat card sparklines (same helper as the dashboards)
        var feeDefaulterSpark = @json($cards['spark']);
        dashSparkline('#fd-spark-count', 'area', '#f41127', 'Defaulters', feeDefaulterSpark.defaulters.data, feeDefaulterSpark.defaulters.labels, false);
        dashSparkline('#fd-spark-outstanding', 'area', '#ffc107', 'Outstanding', feeDefaulterSpark.outstanding.data, feeDefaulterSpark.outstanding.labels, true);
        dashSparkline('#fd-spark-unpaid', 'area', '#0d6efd', 'Unpaid', feeDefaulterSpark.unpaid.data, feeDefaulterSpark.unpaid.labels, true);
        dashSparkline('#fd-spark-months', 'bar', '#0dcaf0', 'Defaulters', feeDefaulterSpark.months.data, feeDefaulterSpark.months.labels, false);

        // Any filter dropdown change applies the filter (Search button stays as a fallback)
        $('#feeDefaulterForm select').on('change', function() {
            // Class changed: old section may not belong to it, so clear it (page reload lists the new class sections)
            if (this.id === 'feeDefaulterClass') {
                $('#feeDefaulterSection').val('');
            }
            $('#feeDefaulterForm').trigger('submit');
        });

        var feeDefaulterSectionsUrl = @json(route('fee_defaulters.sections', ['classId' => '__ID__']));
        var feeDefaulterHasRows = @json(count($rows) > 0);

        // Empty result: plain message row (DataTables does not accept colspan rows)
        if (feeDefaulterHasRows) {
            $('#feeDefaulterTable').DataTable({
                pageLength: 50,
                order: [],
                columnDefs: [{ orderable: false, targets: [1, 11] }],
                language: { search: 'Search:' }
            });
        } else {
            $('#feeDefaulterTable tbody').html('<tr><td colspan="12" class="text-center text-muted py-4">No defaulters found for this filter.</td></tr>');
        }

        // old: class change -> AJAX load of sections (now the form submits on change and the reloaded page renders the sections;
        // the sections route + this code are kept in case the auto submit is removed)
        $('#feeDefaulterClass').on('change.sectionsAjax', function() {
            var classId = $(this).val();
            var $section = $('#feeDefaulterSection');
            $section.html('<option value="">All sections</option>');
            if (!classId) {
                return;
            }
            $.get(feeDefaulterSectionsUrl.replace('__ID__', classId), function(sections) {
                $.each(sections, function(i, s) {
                    $section.append($('<option>').val(s.id).text(s.name));
                });
            }).fail(function() {
                toastr.error('Could not load sections.');
            });
        });
    });
</script>
@endpush
