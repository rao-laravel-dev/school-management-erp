@extends($current_layout)
@section('content')

<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Fees Collection</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bx bx-home-alt"></i></a></li>
                <li class="breadcrumb-item active" aria-current="page">Concessions</li>
            </ol>
        </nav>
    </div>
</div>

{{-- Filters --}}
<div class="card radius-10 mb-3">
    <div class="card-header bg-transparent">
        <h5 class="mb-0 text-primary">Concessions</h5>
    </div>
    <div class="card-body">
        <form method="GET" action="{{ route('concessions.index') }}" id="concessionForm">
            <div class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label mb-1" for="concessionYear">Academic Year</label>
                    <select name="academic_year_id" id="concessionYear" class="form-select form-select-sm">
                        @foreach($years as $y)
                        <option value="{{ $y->id }}" {{ (int) $filters['academic_year_id'] === (int) $y->id ? 'selected' : '' }}>{{ $y->name }}{{ $y->is_current ? ' (Current)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1" for="concessionClass">Class</label>
                    <select name="class_id" id="concessionClass" class="form-select form-select-sm">
                        <option value="">Whole school</option>
                        @foreach($schoolClasses as $c)
                        <option value="{{ $c->id }}" {{ (int) $filters['class_id'] === (int) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1" for="concessionSection">Section</label>
                    <select name="section_id" id="concessionSection" class="form-select form-select-sm">
                        <option value="">All sections</option>
                        @foreach($sections as $s)
                        <option value="{{ $s->id }}" {{ (int) $filters['section_id'] === (int) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1" for="concessionPolicy">Discount Policy</label>
                    <select name="discount_policy_id" id="concessionPolicy" class="form-select form-select-sm">
                        <option value="">All policies</option>
                        @foreach($policies as $p)
                        <option value="{{ $p->id }}" {{ (int) $filters['discount_policy_id'] === (int) $p->id ? 'selected' : '' }}>{{ $p->name }}{{ $p->status ? '' : ' (Inactive)' }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- Dropdowns apply on change (the table and cards reload by AJAX); the DataTables search box searches inside the list; Reset (red) loads the clean URL = defaults --}}
                <div class="col-md-2 d-flex">
                    <a href="{{ route('concessions.index') }}" class="btn btn-danger btn-sm flex-fill" id="concessionResetBtn"><i class="bx bx-reset"></i> Reset</a>
                </div>
            </div>
        </form>
        <small class="text-muted d-block mt-2">
            Lists students who hold a discount or got one in the selected session. Status badge: Active = holds an active policy, Policy off = all policies switched off,
            Removed = the discount was taken off the student, but fee rows of the session still carry it.
            "Given" is the discount saved on the student's fee rows in the whole session; it is the student's total (fee rows do not store which policy gave it),
            so the policy filter only limits which students are listed. Value shows today's policy setting.
        </small>
    </div>
</div>

{{-- Summary cards (same stat card as the dashboards). Values are refreshed by JS when a filter changes --}}
<div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 gy-4 mb-3" id="concessionCards">
    <x-dashboard-stat title="Students with Concession" :value="number_format($cards['students'])" icon="bx bx-user-check" color="primary">
        <small class="text-secondary">In this filter</small>
    </x-dashboard-stat>
    <x-dashboard-stat title="Total Concession Given" :value="'Rs ' . number_format($cards['given'], 2)" icon="bx bx-gift" color="success">
        <small class="text-secondary">In the selected session</small>
    </x-dashboard-stat>
    <x-dashboard-stat title="Top Policy" :value="$cards['top_name']" icon="bx bx-medal" color="warning">
        <small class="text-secondary">{{ number_format($cards['top_students']) }} student(s)</small>
    </x-dashboard-stat>
    <x-dashboard-stat title="Average per Student" :value="'Rs ' . number_format($cards['avg'], 2)" icon="bx bx-calculator" color="info">
        <small class="text-secondary">Given in the session</small>
    </x-dashboard-stat>
</div>

{{-- List --}}
<div class="card radius-10">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="mb-0">Concessions List</h5>
            <small class="text-muted">Search: student name, admission no</small>
        </div>
        {{-- Prints the current filter bar + the search box text (JS builds the link) --}}
        {{-- Ticked rows print only those (inside the filter); nothing ticked = every filtered row --}}
        <button type="button" class="btn btn-outline-primary btn-sm" id="concessionPrintBtn"><i class="bx bx-printer"></i> Print<span id="concessionPrintCount"></span></button>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm table-striped table-bordered align-middle" id="concessionTable" style="width: 100%;">
                <thead class="table-light">
                    <tr>
                        <th style="width: 30px;"><input type="checkbox" class="form-check-input" id="concessionCheckAll" title="Select all on this page"></th>
                        <th style="width: 40px;">#</th>
                        <th>Student</th>
                        <th>Class / Section</th>
                        <th>Policy / Type</th>
                        <th>Value</th>
                        <th class="text-end">Monthly</th>
                        <th class="text-end">Months</th>
                        <th class="text-end">Given in Session</th>
                        <th class="text-end">Waived at Collection</th>
                        <th>Status</th>
                    </tr>
                </thead>
                {{-- Rows come from the concessions.data route (DataTables server-side processing) --}}
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

@endsection

@push('styles')
<style>
    /* Summary cards: light tint + soft border matching each icon colour (blue / green / yellow / cyan). Dark mode = html.dark-theme */
    #concessionCards > .col:nth-child(1) .dash-stat { background-color: rgb(13 110 253 / .08); border: 1px solid rgb(13 110 253 / .25); }
    #concessionCards > .col:nth-child(2) .dash-stat { background-color: rgb(23 160 14 / .08); border: 1px solid rgb(23 160 14 / .25); }
    #concessionCards > .col:nth-child(3) .dash-stat { background-color: rgb(255 193 7 / .12); border: 1px solid rgb(255 193 7 / .35); }
    #concessionCards > .col:nth-child(4) .dash-stat { background-color: rgb(13 202 240 / .10); border: 1px solid rgb(13 202 240 / .30); }
    html.dark-theme #concessionCards > .col:nth-child(1) .dash-stat { background-color: rgb(13 110 253 / .16); border-color: rgb(13 110 253 / .40); }
    html.dark-theme #concessionCards > .col:nth-child(2) .dash-stat { background-color: rgb(23 160 14 / .16); border-color: rgb(23 160 14 / .40); }
    html.dark-theme #concessionCards > .col:nth-child(3) .dash-stat { background-color: rgb(255 193 7 / .16); border-color: rgb(255 193 7 / .40); }
    html.dark-theme #concessionCards > .col:nth-child(4) .dash-stat { background-color: rgb(13 202 240 / .16); border-color: rgb(13 202 240 / .40); }
</style>
@endpush

@push('scripts')
<script>
    $(function() {
        var concessionIndexUrl = @json(route('concessions.index'));
        var concessionDataUrl = @json(route('concessions.data'));
        var concessionSectionsUrl = @json(route('concessions.sections', ['classId' => '__ID__']));
        var concessionPrintUrl = @json(route('concessions.print'));

        // Cards need a refresh only after a filter change (the next data request asks for them)
        var concessionNeedCards = false;

        function concessionEsc(value) {
            return $('<div>').text(value === null || value === undefined ? '' : value).html();
        }

        function concessionMoney(value) {
            return 'Rs ' + Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        // ---------- Cards (in order: students, given, top policy, average) ----------
        function concessionSetCard(index, value, note) {
            var $card = $('#concessionCards .dash-stat').eq(index);
            $card.find('h4').text(value);
            $card.find('.dash-stat-text small').text(note);
        }

        function concessionDrawCards(cards) {
            concessionSetCard(0, Number(cards.students).toLocaleString('en-US'), 'In this filter');
            concessionSetCard(1, concessionMoney(cards.given), 'In the selected session');
            concessionSetCard(2, cards.top_name, Number(cards.top_students).toLocaleString('en-US') + ' student(s)');
            concessionSetCard(3, concessionMoney(cards.avg), 'Given in the session');
        }

        // ---------- Filter bar ----------
        function concessionFilterData() {
            return {
                academic_year_id: $('#concessionYear').val(),
                class_id: $('#concessionClass').val(),
                section_id: $('#concessionSection').val(),
                discount_policy_id: $('#concessionPolicy').val()
            };
        }

        // ---------- DataTable (server-side processing, same style as Fee Vouchers) ----------
        // A failed request shows a toastr instead of the browser alert
        $.fn.dataTable.ext.errMode = 'none';

        var concessionStatusBadges = {
            active: ['bg-success', 'Active'],
            policy_off: ['bg-warning text-dark', 'Policy off'],
            removed: ['bg-secondary', 'Removed']
        };

        var concessionTable = $('#concessionTable').DataTable({
            processing: true,
            serverSide: true,
            searchDelay: 400,
            pageLength: 50,
            lengthMenu: [[25, 50, 100, 200], [25, 50, 100, 200]],
            order: [],
            columns: [
                {
                    data: null, orderable: false, searchable: false,
                    render: function(d, t, row) {
                        return '<input type="checkbox" class="form-check-input concession-check" value="' + Number(row.id) + '">';
                    }
                },
                {
                    // Row number across pages (page start + position), re-numbered on every draw (search / sort / paging)
                    data: null, orderable: false, searchable: false,
                    render: function(d, t, row, meta) {
                        return meta.settings._iDisplayStart + meta.row + 1;
                    }
                },
                {
                    data: 'name',
                    render: function(d, t, row) {
                        return '<div class="fw-bold">' + concessionEsc(d) + '</div><small class="text-muted">' + concessionEsc(row.admission_no) + '</small>';
                    }
                },
                { data: 'class_section', orderable: false, render: function(d) { return concessionEsc(d); } },
                {
                    data: 'policies', orderable: false,
                    render: function(d) {
                        if (!d || !d.length) {
                            return '-';
                        }
                        var html = '';
                        $.each(d, function(i, p) {
                            html += '<div>' + concessionEsc(p.name) + ' <span class="badge bg-light-info text-info">' + concessionEsc(p.type) + '</span>'
                                + (p.active ? '' : ' <span class="badge bg-warning text-dark">Off</span>') + '</div>';
                        });
                        return html;
                    }
                },
                {
                    data: 'policies', orderable: false,
                    render: function(d) {
                        if (!d || !d.length) {
                            return '-';
                        }
                        var html = '';
                        $.each(d, function(i, p) {
                            html += '<div>' + concessionEsc(p.value) + '</div>';
                        });
                        return html;
                    }
                },
                { data: 'monthly', orderable: false, className: 'text-end', render: function(d) { return concessionEsc(d); } },
                { data: 'months', className: 'text-end', render: function(d) { return concessionEsc(d); } },
                { data: 'given', className: 'text-end', render: function(d) { return '<span class="fw-bold">' + concessionEsc(d) + '</span>'; } },
                { data: 'waived', orderable: false, className: 'text-end', render: function(d) { return concessionEsc(d); } },
                {
                    data: 'status', orderable: false,
                    render: function(d) {
                        var b = concessionStatusBadges[d] || ['bg-secondary', d];
                        return '<span class="badge ' + b[0] + '">' + concessionEsc(b[1]) + '</span>';
                    }
                }
            ],
            language: { search: 'Search:', emptyTable: 'No concessions found for this filter.' },
            ajax: {
                url: concessionDataUrl,
                type: 'GET',
                data: function(d) {
                    $.extend(d, concessionFilterData());
                    if (concessionNeedCards) {
                        d.with_cards = 1;
                    }
                },
                dataSrc: function(json) {
                    if (json.cards) {
                        concessionNeedCards = false;
                        concessionDrawCards(json.cards);
                    }
                    return json.data;
                }
            },
            // Small length select + search box (this table only)
            initComplete: function() {
                var $wrap = $('#concessionTable_wrapper');
                $wrap.find('.dataTables_length select').addClass('form-select-sm');
                $wrap.find('.dataTables_filter input').addClass('form-control-sm');
            },
            // Every redraw (filter change, search, sort, another page) clears the selection
            drawCallback: function() {
                $('#concessionCheckAll').prop('checked', false);
                concessionSyncSelection();
            }
        });

        concessionTable.on('error.dt', function() {
            toastr.clear();
            toastr.error('Could not load the concessions.');
        });

        // Filter changed: reload the table (page 1) and the cards, keep the URL in step so a browser reload keeps the filter
        function concessionApplyFilters() {
            concessionNeedCards = true;
            if (window.history && history.replaceState) {
                history.replaceState(null, '', concessionIndexUrl + '?' + $.param(concessionFilterData()));
            }
            concessionTable.ajax.reload();
        }

        // ---------- Selection (current page) ----------
        function concessionSyncSelection() {
            var count = $('.concession-check:checked').length;
            $('#concessionPrintCount').text(count ? ' selected (' + count + ')' : '');
            $('#concessionCheckAll').prop('checked', count > 0 && count === $('.concession-check').length);
        }

        $('#concessionCheckAll').on('change', function() {
            $('.concession-check').prop('checked', this.checked);
            concessionSyncSelection();
        });
        $(document).on('change', '.concession-check', concessionSyncSelection);

        // Print: current filter bar + the DataTables search box text (q), opens the print page in a new tab.
        // Ticked rows are sent as ids (server still applies the filter); nothing ticked = all filtered rows
        $('#concessionPrintBtn').on('click', function() {
            var params = $.extend(concessionFilterData(), { q: concessionTable.search() });
            var ids = $('.concession-check:checked').map(function() {
                return $(this).val();
            }).get();
            if (ids.length) {
                params.ids = ids.join(',');
            }
            window.open(concessionPrintUrl + '?' + $.param(params), '_blank');
        });

        $('#concessionForm').on('submit', function(e) {
            e.preventDefault();
        });

        // Dropdowns apply on change (table + cards reload by AJAX)
        $('#concessionYear, #concessionSection, #concessionPolicy').on('change', concessionApplyFilters);

        // Class changed: load its sections (own route), the old section no longer applies
        $('#concessionClass').on('change', function() {
            var classId = $(this).val();
            var $section = $('#concessionSection').html('<option value="">All sections</option>');

            if (!classId) {
                concessionApplyFilters();
                return;
            }

            $.get(concessionSectionsUrl.replace('__ID__', classId), function(sections) {
                $.each(sections, function(i, s) {
                    $section.append($('<option>').val(s.id).text(s.name));
                });
                concessionApplyFilters();
            }).fail(function() {
                toastr.error('Could not load sections.');
            });
        });
    });
</script>
@endpush
