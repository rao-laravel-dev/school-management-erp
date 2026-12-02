@extends($current_layout)
@section('content')

@php
    $statusLabels = ['unpaid' => 'Unpaid', 'paid' => 'Paid', 'cancelled' => 'Cancelled', 'all' => 'All'];
    // old: $query = request()->query(); $parts = $printable > 0 ? (int) ceil($printable / $printLimit) : 0; (Print these is built by JS now)
@endphp

<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Fees Collection</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bx bx-home-alt"></i></a></li>
                <li class="breadcrumb-item active" aria-current="page">Fee Vouchers</li>
            </ol>
        </nav>
    </div>
</div>

{{-- Filters --}}
<div class="card radius-10 mb-3">
    <div class="card-header bg-transparent">
        <h5 class="mb-0 text-primary">Fee Vouchers</h5>
    </div>
    <div class="card-body">
        <form method="GET" action="{{ route('fee_vouchers.index') }}" id="feeVoucherForm">
            <div class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label mb-1" for="feeVoucherYear">Academic Year</label>
                    <select name="academic_year_id" id="feeVoucherYear" class="form-select form-select-sm">
                        @foreach($years as $y)
                        <option value="{{ $y->id }}" {{ (int) $filters['academic_year_id'] === (int) $y->id ? 'selected' : '' }}>{{ $y->name }}{{ $y->is_current ? ' (Current)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1" for="feeVoucherMonth">Month</label>
                    <select name="month" id="feeVoucherMonth" class="form-select form-select-sm">
                        <option value="">All months</option>
                        @foreach($months as $value => $label)
                        <option value="{{ $value }}" {{ $filters['month'] === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1" for="feeVoucherClass">Class</label>
                    <select name="class_id" id="feeVoucherClass" class="form-select form-select-sm">
                        <option value="">Whole school</option>
                        @foreach($schoolClasses as $c)
                        <option value="{{ $c->id }}" {{ (int) $filters['class_id'] === (int) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1" for="feeVoucherSection">Section</label>
                    <select name="section_id" id="feeVoucherSection" class="form-select form-select-sm">
                        <option value="">All sections</option>
                        @foreach($sections as $s)
                        <option value="{{ $s->id }}" {{ (int) $filters['section_id'] === (int) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1" for="feeVoucherStatus">Status</label>
                    <select name="status" id="feeVoucherStatus" class="form-select form-select-sm">
                        @foreach($statusLabels as $value => $label)
                        <option value="{{ $value }}" {{ $filters['status'] === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- old: Per Page select (the DataTables "Show N entries" menu replaces it)
                <div class="col-md-2">
                    <label class="form-label mb-1" for="feeVoucherPerPage">Per Page</label>
                    <select name="per_page" id="feeVoucherPerPage" class="form-select form-select-sm">
                        @foreach([25, 50, 100, 200] as $n)
                        <option value="{{ $n }}" {{ (int) $perPage === $n ? 'selected' : '' }}>{{ $n }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label mb-1" for="feeVoucherSearch">Search</label>
                    <input type="text" name="search" id="feeVoucherSearch" class="form-control form-control-sm" maxlength="100" value="{{ $filters['search'] }}" placeholder="Student name, admission no, voucher no{{ $onebillEnabled ? ' or 1Bill no' : '' }}">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill" id="feeVoucherSearchBtn"><i class="bx bx-search"></i> Search</button>
                    <a href="{{ route('fee_vouchers.index') }}" class="btn btn-danger btn-sm flex-fill" id="feeVoucherResetBtn"><i class="bx bx-reset"></i> Reset</a>
                </div>
                --}}
                {{-- Dropdowns apply on change (the table and cards reload by AJAX); the DataTables search box searches inside the list; Reset (red) loads the clean URL = defaults --}}
                <div class="col-md-2 d-flex">
                    <a href="{{ route('fee_vouchers.index') }}" class="btn btn-danger btn-sm flex-fill" id="feeVoucherResetBtn"><i class="bx bx-reset"></i> Reset</a>
                </div>
            </div>
        </form>
        <small class="text-muted d-block mt-2">
            Cards show the whole filter bar (they ignore the Status filter and the search box). Unpaid = amount payable today (after due date once the due date has passed).
            Paid = voucher amount; the money actually received (with late fee) is in the Collect Report.
        </small>
    </div>
</div>

{{-- Summary cards: same stat card as the dashboards (<x-dashboard-stat> + ApexCharts sparkline). Values are refreshed by JS when a filter changes --}}
<div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 gy-4 mb-3">
    <x-dashboard-stat title="Total Vouchers" :value="number_format($cards['total'])" icon="bx bx-receipt" color="primary" spark-id="fv-spark-total">
        <small class="text-secondary">{{ number_format($cards['unpaid_count']) }} unpaid, {{ number_format($cards['paid_count']) }} paid</small>
    </x-dashboard-stat>
    <x-dashboard-stat title="Unpaid Amount" :value="'Rs ' . number_format($cards['unpaid_amount'], 2)" icon="bx bx-wallet" color="warning" spark-id="fv-spark-unpaid">
        <small class="text-secondary">{{ number_format($cards['unpaid_count']) }} voucher(s)</small>
    </x-dashboard-stat>
    <x-dashboard-stat title="Paid Vouchers (value)" :value="'Rs ' . number_format($cards['paid_amount'], 2)" icon="bx bx-check-circle" color="success" spark-id="fv-spark-paid">
        <small class="text-secondary">{{ number_format($cards['paid_count']) }} voucher(s)</small>
    </x-dashboard-stat>
    <x-dashboard-stat title="Cancelled" :value="number_format($cards['cancelled_count'])" icon="bx bx-x-circle" color="danger" spark-id="fv-spark-cancelled">
        <small class="text-secondary">Voucher(s) cancelled</small>
    </x-dashboard-stat>
</div>

{{-- List --}}
<div class="card radius-10">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="mb-0">Vouchers List</h5>
            <small class="text-muted">Search: student name, admission no, voucher no{{ $onebillEnabled ? ', 1Bill no' : '' }}</small>
        </div>
        @can('manage-fee-vouchers')
        <div class="d-flex flex-wrap gap-2">
            {{-- Shown by JS when a class and a month of the current session are selected --}}
            <button type="button" class="btn btn-success btn-sm d-none" id="feeVoucherGenerateBtn"><i class="bx bx-plus-circle"></i> Generate for this class</button>

            {{-- Print these: all non-cancelled vouchers of the filter + search box; JS turns it into a Part dropdown above {{ $printLimit }} vouchers --}}
            <div class="btn-group">
                <button type="button" class="btn btn-outline-primary btn-sm" id="feeVoucherPrintAllBtn" aria-expanded="false" disabled><i class="bx bx-printer"></i> Print these (<span id="feeVoucherPrintable">0</span>)</button>
                <ul class="dropdown-menu" id="feeVoucherPrintParts"></ul>
            </div>
            {{-- old: server-rendered Print these (link or Part dropdown from $printable / $parts)
            @if($printable <= 0)
            <button type="button" class="btn btn-outline-primary btn-sm" disabled id="feeVoucherPrintAllBtn"><i class="bx bx-printer"></i> Print these (0)</button>
            @elseif($parts <= 1)
            <a href="{{ route('fee_vouchers.print_list', $query) }}" target="_blank" class="btn btn-outline-primary btn-sm" id="feeVoucherPrintAllBtn"><i class="bx bx-printer"></i> Print these ({{ number_format($printable) }})</a>
            @else
            (Part dropdown)
            @endif
            --}}

            <button type="button" class="btn btn-outline-secondary btn-sm" id="feeVoucherPrintSelectedBtn" disabled><i class="bx bx-printer"></i> Print selected (<span id="feeVoucherSelectedCount">0</span>)</button>
        </div>
        @endcan
    </div>
    <div class="card-body">
        {{-- old: Print selected posted the ticked ids from this hidden form (now a GET link built by JS, see feeVoucherPrintIdsUrl)
        @can('manage-fee-vouchers')
        <form method="POST" action="{{ route('fee_vouchers.print_selected') }}" target="_blank" id="feeVoucherPrintSelectedForm">
            @csrf
        </form>
        @endcan
        --}}

        <div class="table-responsive">
            <table class="table table-striped table-bordered align-middle" id="feeVoucherTable" style="width: 100%;">
                <thead>
                    <tr>
                        @can('manage-fee-vouchers')
                        <th style="width: 30px;"><input type="checkbox" class="form-check-input" id="feeVoucherCheckAll" title="Select all on this page"></th>
                        @endcan
                        <th>Voucher No</th>
                        @if($onebillEnabled)
                        <th>1Bill No</th>
                        @endif
                        <th>Month</th>
                        <th>Student</th>
                        <th>Roll No</th>
                        <th>Class / Section</th>
                        <th>Issue Date</th>
                        <th>Due Date</th>
                        <th class="text-end">Payable by Due Date</th>
                        <th class="text-end">Payable After Due Date</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                {{-- Rows come from the fee_vouchers.data route (DataTables server-side processing).
                old: server-rendered rows ($vouchers->forelse, placement array) + {{ $vouchers->links('pagination::bootstrap-5') }} under the table --}}
                <tbody></tbody>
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
        var feeVoucherCanManage = @json(auth()->user()->can('manage-fee-vouchers'));
        var feeVoucherCanCollect = @json(auth()->user()->can('access-fee-collections'));
        var feeVoucherOnebill = @json($onebillEnabled);
        var feeVoucherCurrentYear = @json((int) $currentYearId);
        var feeVoucherPrintLimit = @json($printLimit);

        var feeVoucherIndexUrl = @json(route('fee_vouchers.index'));
        var feeVoucherDataUrl = @json(route('fee_vouchers.data'));
        var feeVoucherSectionsUrl = @json(route('fee_vouchers.sections', ['classId' => '__ID__']));
        var feeVoucherPrintUrl = @json(route('fee_vouchers.print_list'));
        var feeVoucherPdfUrl = @json(route('fees.voucher.pdf', ['voucher' => '__ID__']));
        var feeVoucherCollectUrl = @json(route('fees.collect.show', ['student' => '__ID__']));

        // Cards need a refresh only after a filter change (the next data request asks for them)
        var feeVoucherNeedCards = false;

        function feeVoucherEsc(value) {
            return $('<div>').text(value === null || value === undefined ? '' : value).html();
        }

        function feeVoucherMoney(value) {
            return 'Rs ' + Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        // ---------- Cards ----------
        function feeVoucherSetCard(sparkSelector, value, note) {
            var $card = $(sparkSelector).closest('.dash-stat');
            $card.find('h4').text(value);
            $card.find('.dash-stat-text small').text(note);
        }

        function feeVoucherSpark(selector, type, color, name, series, isMoney) {
            $(selector).empty();
            dashSparkline(selector, type, color, name, series.data, series.labels, isMoney);
        }

        function feeVoucherDrawSparks(cards) {
            feeVoucherSpark('#fv-spark-total', 'area', '#0d6efd', 'Vouchers', cards.spark.total, false);
            feeVoucherSpark('#fv-spark-unpaid', 'area', '#ffc107', 'Unpaid', cards.spark.unpaid, true);
            feeVoucherSpark('#fv-spark-paid', 'area', '#198754', 'Paid', cards.spark.paid, true);
            feeVoucherSpark('#fv-spark-cancelled', 'bar', '#f41127', 'Cancelled', cards.spark.cancelled, false);
        }

        function feeVoucherDrawCards(cards) {
            feeVoucherSetCard('#fv-spark-total', Number(cards.total).toLocaleString('en-US'), Number(cards.unpaid_count).toLocaleString('en-US') + ' unpaid, ' + Number(cards.paid_count).toLocaleString('en-US') + ' paid');
            feeVoucherSetCard('#fv-spark-unpaid', feeVoucherMoney(cards.unpaid_amount), Number(cards.unpaid_count).toLocaleString('en-US') + ' voucher(s)');
            feeVoucherSetCard('#fv-spark-paid', feeVoucherMoney(cards.paid_amount), Number(cards.paid_count).toLocaleString('en-US') + ' voucher(s)');
            feeVoucherSetCard('#fv-spark-cancelled', Number(cards.cancelled_count).toLocaleString('en-US'), 'Voucher(s) cancelled');
            feeVoucherDrawSparks(cards);
        }

        feeVoucherDrawSparks(@json($cards));

        // ---------- Filter bar ----------
        function feeVoucherFilterData() {
            return {
                academic_year_id: $('#feeVoucherYear').val(),
                month: $('#feeVoucherMonth').val(),
                class_id: $('#feeVoucherClass').val(),
                section_id: $('#feeVoucherSection').val(),
                status: $('#feeVoucherStatus').val()
            };
        }

        // Generate button: only with a class + a month of the current session
        function feeVoucherToggleGenerate() {
            var f = feeVoucherFilterData();
            var show = f.class_id && f.month && Number(f.academic_year_id) === feeVoucherCurrentYear;
            $('#feeVoucherGenerateBtn').toggleClass('d-none', !show);
        }

        // ---------- Print these ----------
        function feeVoucherPrintHref(part) {
            var params = $.extend(feeVoucherFilterData(), { q: feeVoucherTable.search(), part: part });
            return feeVoucherPrintUrl + '?' + $.param(params);
        }

        // Called with every data response: number of printable (not cancelled) vouchers of filter + search
        function feeVoucherSetPrintable(count) {
            var $btn = $('#feeVoucherPrintAllBtn');
            var $menu = $('#feeVoucherPrintParts').empty();
            count = Number(count) || 0;

            $('#feeVoucherPrintable').text(count.toLocaleString('en-US'));
            $btn.prop('disabled', count <= 0);

            if (count > feeVoucherPrintLimit) {
                // Bigger than one PDF: the button becomes a dropdown of parts
                $btn.attr('data-bs-toggle', 'dropdown').addClass('dropdown-toggle');
                var parts = Math.ceil(count / feeVoucherPrintLimit);
                for (var p = 1; p <= parts; p++) {
                    var from = (p - 1) * feeVoucherPrintLimit + 1;
                    var to = Math.min(p * feeVoucherPrintLimit, count);
                    $menu.append($('<li>').append($('<a class="dropdown-item" target="_blank">').attr('href', feeVoucherPrintHref(p)).text('Part ' + p + ': ' + from + ' - ' + to)));
                }
            } else {
                $btn.removeAttr('data-bs-toggle').removeClass('dropdown-toggle');
            }
        }

        $('#feeVoucherPrintAllBtn').on('click', function() {
            if (!$(this).attr('data-bs-toggle')) {
                window.open(feeVoucherPrintHref(1), '_blank');
            }
        });

        // ---------- Selection (current page) ----------
        function feeVoucherSyncSelection() {
            var count = $('.fee-voucher-check:checked').length;
            $('#feeVoucherSelectedCount').text(count);
            $('#feeVoucherPrintSelectedBtn').prop('disabled', count === 0);
            $('#feeVoucherCheckAll').prop('checked', count > 0 && count === $('.fee-voucher-check').length);
        }

        $('#feeVoucherCheckAll').on('change', function() {
            $('.fee-voucher-check').prop('checked', this.checked);
            feeVoucherSyncSelection();
        });
        $(document).on('change', '.fee-voucher-check', feeVoucherSyncSelection);

        // Print selected: same GET link as the bulk Print Vouchers (fees.voucher.print?ids=1,2,3) = the same PDF response as single print / Print these
        var feeVoucherPrintIdsUrl = @json(route('fees.voucher.print'));

        $('#feeVoucherPrintSelectedBtn').on('click', function() {
            var ids = $('.fee-voucher-check:checked').map(function() {
                return $(this).val();
            }).get();

            if (!ids.length) {
                return;
            }
            window.open(feeVoucherPrintIdsUrl + '?ids=' + ids.join(','), '_blank');
        });

        // old: POST form (fee_vouchers.print_selected, hidden ids[] inputs, target _blank)
        // $('#feeVoucherPrintSelectedBtn').on('click', function() {
        //     var $form = $('#feeVoucherPrintSelectedForm');
        //     $form.find('input[name="ids[]"]').remove();
        //     $('.fee-voucher-check:checked').each(function() {
        //         $form.append($('<input type="hidden" name="ids[]">').val($(this).val()));
        //     });
        //     $form.trigger('submit');
        // });

        // ---------- DataTable (server-side processing, same style as Fee Defaulters) ----------
        // A failed request shows a toastr instead of the browser alert
        $.fn.dataTable.ext.errMode = 'none';

        var feeVoucherBadges = { unpaid: 'bg-warning text-dark', paid: 'bg-success', cancelled: 'bg-secondary' };
        var feeVoucherColumns = [];

        if (feeVoucherCanManage) {
            feeVoucherColumns.push({
                data: null, orderable: false, searchable: false,
                render: function(d, t, row) {
                    return row.status === 'cancelled' ? '' : '<input type="checkbox" class="form-check-input fee-voucher-check" value="' + Number(row.id) + '">';
                }
            });
        }
        feeVoucherColumns.push({ data: 'voucher_no', render: function(d) { return '<span class="fw-bold">' + feeVoucherEsc(d) + '</span>'; } });
        if (feeVoucherOnebill) {
            feeVoucherColumns.push({ data: 'consumer_no', className: 'text-nowrap', render: function(d) { return feeVoucherEsc(d); } });
        }
        feeVoucherColumns.push({ data: 'period_label', render: function(d) { return feeVoucherEsc(d); } });
        feeVoucherColumns.push({
            data: 'name',
            render: function(d, t, row) {
                return '<div class="fw-bold">' + feeVoucherEsc(d) + '</div><small class="text-muted">' + feeVoucherEsc(row.admission_no) + '</small>';
            }
        });
        feeVoucherColumns.push({ data: 'roll_no', orderable: false, render: function(d) { return feeVoucherEsc(d); } });
        feeVoucherColumns.push({ data: 'class_section', orderable: false, render: function(d) { return feeVoucherEsc(d); } });
        feeVoucherColumns.push({ data: 'issue_date', render: function(d) { return feeVoucherEsc(d); } });
        feeVoucherColumns.push({
            data: 'due_date',
            render: function(d, t, row) {
                return row.overdue ? '<span class="text-danger fw-bold">' + feeVoucherEsc(d) + '</span>' : feeVoucherEsc(d);
            }
        });
        feeVoucherColumns.push({ data: 'amount_before_due', className: 'text-end', render: function(d) { return feeVoucherEsc(d); } });
        feeVoucherColumns.push({ data: 'amount_after_due', className: 'text-end', render: function(d) { return feeVoucherEsc(d); } });
        feeVoucherColumns.push({
            data: 'status',
            render: function(d) {
                return '<span class="badge ' + (feeVoucherBadges[d] || 'bg-secondary') + '">' + feeVoucherEsc(d.charAt(0).toUpperCase() + d.slice(1)) + '</span>';
            }
        });
        feeVoucherColumns.push({
            data: null, orderable: false, searchable: false, className: 'text-nowrap',
            render: function(d, t, row) {
                var html = '';
                var id = Number(row.id);
                if (feeVoucherCanManage && row.status !== 'cancelled') {
                    html += '<a href="' + feeVoucherPdfUrl.replace('__ID__', id) + '" target="_blank" class="btn btn-outline-primary btn-sm me-1" title="Print"><i class="bx bx-printer"></i></a>';
                }
                if (feeVoucherCanCollect) {
                    html += '<a href="' + feeVoucherCollectUrl.replace('__ID__', Number(row.student_id)) + '" class="btn btn-outline-success btn-sm me-1" title="Collect Fee"><i class="bx bx-money"></i> Collect</a>';
                }
                if (feeVoucherCanManage && row.status !== 'paid') {
                    html += '<button type="button" class="btn btn-outline-warning btn-sm me-1 fee-voucher-regenerate" data-student="' + Number(row.student_id) + '" data-month="' + feeVoucherEsc(row.period) + '" data-no="' + Number(row.voucher_no) + '" title="Regenerate"><i class="bx bx-refresh"></i></button>';
                }
                if (feeVoucherCanManage && row.status === 'unpaid') {
                    html += '<button type="button" class="btn btn-outline-danger btn-sm fee-voucher-cancel" data-id="' + id + '" data-no="' + Number(row.voucher_no) + '" title="Cancel"><i class="bx bx-x-circle"></i></button>';
                }
                return html;
            }
        });

        var feeVoucherTable = $('#feeVoucherTable').DataTable({
            processing: true,
            serverSide: true,
            searchDelay: 400,
            pageLength: 50,
            lengthMenu: [[25, 50, 100, 200], [25, 50, 100, 200]],
            order: [],
            columns: feeVoucherColumns,
            language: { search: 'Search:', emptyTable: 'No vouchers found for this filter.' },
            ajax: {
                url: feeVoucherDataUrl,
                type: 'GET',
                data: function(d) {
                    $.extend(d, feeVoucherFilterData());
                    if (feeVoucherNeedCards) {
                        d.with_cards = 1;
                    }
                },
                dataSrc: function(json) {
                    if (json.cards) {
                        feeVoucherNeedCards = false;
                        feeVoucherDrawCards(json.cards);
                    }
                    feeVoucherSetPrintable(json.printable);
                    return json.data;
                }
            },
            drawCallback: function() {
                $('#feeVoucherCheckAll').prop('checked', false);
                feeVoucherSyncSelection();
            }
        });

        feeVoucherTable.on('error.dt', function() {
            toastr.clear();
            toastr.error('Could not load the vouchers.');
        });

        // Filter changed: reload the table (page 1) and the cards, keep the URL in step so a browser reload keeps the filter
        function feeVoucherApplyFilters() {
            feeVoucherNeedCards = true;
            feeVoucherToggleGenerate();
            if (window.history && history.replaceState) {
                history.replaceState(null, '', feeVoucherIndexUrl + '?' + $.param(feeVoucherFilterData()));
            }
            feeVoucherTable.ajax.reload();
        }

        // After a row action / generate: stay on the same page of the table, refresh the cards
        function feeVoucherRefresh(msg) {
            toastr.clear();
            toastr.success(msg);
            feeVoucherNeedCards = true;
            feeVoucherTable.ajax.reload(null, false);
        }

        $('#feeVoucherForm').on('submit', function(e) {
            e.preventDefault();
        });

        // The month list depends on the year, so a year change loads the page again (month cleared)
        $('#feeVoucherYear').on('change', function() {
            var f = feeVoucherFilterData();
            f.month = '';
            window.location.href = feeVoucherIndexUrl + '?' + $.param(f);
        });

        $('#feeVoucherMonth, #feeVoucherSection, #feeVoucherStatus').on('change', feeVoucherApplyFilters);

        // Class changed: load its sections (own route), the old section no longer applies
        $('#feeVoucherClass').on('change', function() {
            var classId = $(this).val();
            var $section = $('#feeVoucherSection').html('<option value="">All sections</option>');

            if (!classId) {
                feeVoucherApplyFilters();
                return;
            }

            $.get(feeVoucherSectionsUrl.replace('__ID__', classId), function(sections) {
                $.each(sections, function(i, s) {
                    $section.append($('<option>').val(s.id).text(s.name));
                });
                feeVoucherApplyFilters();
            }).fail(function() {
                toastr.error('Could not load sections.');
            });
        });

        feeVoucherToggleGenerate();

        function feeVoucherError(xhr) {
            toastr.clear();
            if (xhr.status === 422 && xhr.responseJSON) {
                var msg = xhr.responseJSON.message || 'The request is not valid.';
                if (xhr.responseJSON.errors) {
                    var first = Object.keys(xhr.responseJSON.errors)[0];
                    msg = xhr.responseJSON.errors[first][0];
                }
                toastr.error(msg);
            } else if (xhr.status === 403) {
                toastr.error('You do not have permission for this action.');
            } else {
                toastr.error('Something went wrong.');
            }
        }

        // old: reload the whole page after a row action (toast kept in sessionStorage); the table reloads by AJAX now (feeVoucherRefresh)
        // function feeVoucherReload(msg) {
        //     try { sessionStorage.setItem('feeVoucherToast', msg || ''); } catch (e) {}
        //     setTimeout(function() { location.reload(); }, 800);
        // }

        @can('manage-fee-vouchers')
        var feeVoucherGenerateUrl = @json(route('fees.voucher.generate', ['student' => '__ID__']));
        var feeVoucherCancelUrl = @json(route('fees.voucher.cancel', ['voucher' => '__ID__']));
        var feeVoucherBulkUrl = @json(route('fees.voucher.bulk'));

        function feeVoucherConfirm(title, text, confirmText, confirmClass, onYes) {
            Swal.fire({
                title: title,
                text: text,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: confirmText,
                cancelButtonText: 'No',
                buttonsStyling: false,
                customClass: {
                    popup: 'fee-assignment-swal',
                    confirmButton: 'btn ' + confirmClass + ' btn-sm',
                    cancelButton: 'btn btn-secondary btn-sm'
                }
            }).then(function(result) {
                if (result.isConfirmed) {
                    onYes();
                }
            });
        }

        // Regenerate one voucher (same route as the Collect Fees page; paid vouchers are refused by the server)
        $(document).on('click', '.fee-voucher-regenerate', function() {
            var $btn = $(this);
            feeVoucherConfirm('Regenerate voucher #' + $btn.data('no') + '?', 'Amounts are recalculated, the voucher number stays the same.', 'Yes, regenerate', 'btn-warning', function() {
                $btn.prop('disabled', true);
                $.ajax({
                    url: feeVoucherGenerateUrl.replace('__ID__', $btn.data('student')),
                    type: 'POST',
                    data: { month: $btn.data('month') },
                    success: function(res) {
                        if (res.pdf_url) {
                            window.open(res.pdf_url, '_blank');
                        }
                        feeVoucherRefresh(res.message);
                    },
                    error: function(xhr) {
                        $btn.prop('disabled', false);
                        feeVoucherError(xhr);
                    }
                });
            });
        });

        // Cancel one unpaid voucher
        $(document).on('click', '.fee-voucher-cancel', function() {
            var $btn = $(this);
            feeVoucherConfirm('Cancel voucher #' + $btn.data('no') + '?', 'The voucher will be cancelled. You can reactivate it later by regenerating it.', 'Yes, cancel it', 'btn-danger', function() {
                $btn.prop('disabled', true);
                $.ajax({
                    url: feeVoucherCancelUrl.replace('__ID__', $btn.data('id')),
                    type: 'POST',
                    success: function(res) {
                        feeVoucherRefresh(res.message);
                    },
                    error: function(xhr) {
                        $btn.prop('disabled', false);
                        feeVoucherError(xhr);
                    }
                });
            });
        });

        // Generate vouchers for the filtered class + month (same logic as Collect Fees "Print Vouchers": creates / refreshes unpaid ones)
        $('#feeVoucherGenerateBtn').on('click', function() {
            var $btn = $(this);
            var f = feeVoucherFilterData();
            feeVoucherConfirm('Generate vouchers?', 'Vouchers of the selected month are created for every student of this class / section. Unpaid ones are refreshed, paid ones are skipped.', 'Yes, generate', 'btn-success', function() {
                $btn.prop('disabled', true); // double click guard
                $.ajax({
                    url: feeVoucherBulkUrl,
                    type: 'POST',
                    data: { class_id: f.class_id, section_id: f.section_id, month: f.month },
                    success: function(res) {
                        $btn.prop('disabled', false);
                        if (res.pdf_url) {
                            window.open(res.pdf_url, '_blank');
                        }

                        if (res.skipped && res.skipped.length) {
                            var html = '<ul class="text-start mb-0">';
                            $.each(res.skipped, function(i, s) {
                                html += '<li>' + $('<div>').text(s.name + ': ' + s.reason).html() + '</li>';
                            });
                            html += '</ul>';

                            Swal.fire({
                                title: res.skipped.length + ' student(s) skipped',
                                html: html,
                                icon: 'info',
                                buttonsStyling: false,
                                customClass: {
                                    popup: 'fee-assignment-swal',
                                    confirmButton: 'btn btn-primary btn-sm'
                                }
                            }).then(function() {
                                feeVoucherRefresh(res.message);
                            });
                        } else {
                            feeVoucherRefresh(res.message);
                        }
                    },
                    error: function(xhr) {
                        $btn.prop('disabled', false);
                        feeVoucherError(xhr);
                    }
                });
            });
        });
        @endcan
    });
</script>
@endpush
