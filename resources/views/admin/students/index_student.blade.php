@extends($current_layout)
@section('content')

<x-breadcrumb :items="[
    ['label' => 'Student Information', 'url' => '#'],
    ['label' => 'All Students', 'url' => route('students.index')],
]" />

{{-- old: row-cols-xl-4 (School Left card added, 5 columns); T356: Passed Out card added, 6 columns --}}
<div class="row row-cols-1 row-cols-md-2 row-cols-xl-6 mb-3 align-items-center">

    <div class="col">
        {{-- T356: card click sets the Status filter (Total = All) --}}
        <div class="card radius-10 border-start border-0 border-3 border-primary shadow-sm mb-0 student-status-card" data-status="" role="button" style="cursor:pointer;" title="Show all students">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">Total Students</p>
                        <h5 class="my-0 text-primary fw-bold" id="total-count">{{ $totalCount }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-primary text-primary ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-group'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-success shadow-sm mb-0 student-status-card" data-status="active" role="button" style="cursor:pointer;" title="Show active students">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">Active</p>
                        <h5 class="my-0 text-success fw-bold" id="active-count">{{ $activeCount }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-success text-success ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-check-shield'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-danger shadow-sm mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">Inactive</p>
                        <h5 class="my-0 text-danger fw-bold" id="inactive-count">{{ $inactiveCount }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-danger text-danger ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-x-circle'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-dark shadow-sm mb-0 student-status-card" data-status="left" role="button" style="cursor:pointer;" title="Show School Left students">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">School Left</p>
                        <h5 class="my-0 fw-bold" id="left-count">{{ $leftCount }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light text-dark ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bx-log-out'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- T356: Passed Out card (latest enrollment passed out; click sets the Status filter) --}}
    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-secondary shadow-sm mb-0 student-status-card" data-status="passed_out" role="button" style="cursor:pointer;" title="Show Passed Out students">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">Passed Out</p>
                        <h5 class="my-0 fw-bold text-secondary" id="passed-out-count">{{ $passedOutCount }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light text-secondary ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-graduation'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @can('admit-students')
    <div class="col text-end ms-auto">
        <a href="{{ route('students.create') }}" class="btn btn-primary btn-sm px-4 shadow-sm">
            <i class='bx bx-plus'></i> New Admission
        </a>
    </div>
    @endcan

</div>

<div class="row">
    <div class="col-xl">
        <div class="card radius-10">
            <div class="card-header d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 bg-transparent">
                {{-- Title --}}
                <h5 class="mb-0 text-primary">Student Directory</h5>

                {{-- Right Side Actions --}}
                <div class="d-flex flex-wrap gap-2 align-items-center">

                    {{-- Bulk Import Button: le jayega Bulk Import page pe, filters se independent --}}
                    @can('access-student-import')
                    {{-- old: <a href="{{ route('student_import.index') }}" class="btn btn-info btn-sm" title="Import Students"> (T358 R2: opens the import modal below) --}}
                    <button type="button" class="btn btn-info btn-sm" title="Import Students" data-bs-toggle="modal" data-bs-target="#studentImportModal">
                        <i class="bx bx-import"></i> <span class="d-none d-sm-inline">Import</span>
                    </button>
                    @endcan

                    {{-- T358 R3: bulk approve (shown only while Pending students are ticked) --}}
                    @can('manage-students')
                    <button type="button" id="btn-approve-selected" class="btn btn-success btn-sm d-none">
                        <i class="bx bx-check-circle"></i> Approve selected (<span id="approve-selected-count">0</span>)
                    </button>
                    @endcan

                    {{-- Export Excel Button: JS current filters URL mein attach karke navigate karega --}}
                    @can('access-students')
                    <button type="button" id="btn-export-excel" class="btn btn-success btn-sm" title="Export Excel">
                        <i class="bx bx-file"></i> <span class="d-none d-sm-inline">Export Excel</span>
                    </button>
                    @endcan

                    {{-- Download PDF Button: same filtered data, dompdf se PDF generate hoga --}}
                    @can('access-students')
                    <button type="button" id="btn-export-pdf" class="btn btn-danger btn-sm" title="Download PDF">
                        <i class="bx bxs-file-pdf"></i> <span class="d-none d-sm-inline">Download PDF</span>
                    </button>
                    @endcan

                    {{-- Trash Bin Button (Protected by permission) --}}
                    @can('manage-students')
                    <a href="{{ route('students.trash') }}" class="btn btn-danger btn-sm" title="Trash Bin">
                        <i class="bx bx-trash"></i> <span class="d-none d-sm-inline">Trash Bin</span>
                    </a>
                    @endcan

                    {{-- Record Badge --}}
                    <span class="badge bg-primary m-0 align-self-center" id="directory-badge">
                        Records: {{ $enrollments->count() }}
                    </span>
                </div>
            </div>

            <div class="card-body">
                <div class="row mb-4 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Select Class</label>
                        <select id="filter-class" class="form-select form-select-sm">
                            <option value="">-- Choose Class --</option>
                            @foreach($classes as $cls)
                            <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Select Section</label>
                        <select id="filter-section" class="form-select form-select-sm">
                            <option value="">-- Choose Section --</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Select Group</label>
                        <select id="filter-group" name="group_id" class="form-select form-select-sm">
                            <option value="">-- Choose Group --</option>
                            @if(isset($groups))
                            @foreach($groups as $group)
                            <option value="{{ $group->id }}">{{ $group->name }}</option>
                            @endforeach
                            @endif
                        </select>
                    </div>
                    <div class="col-md-3 mt-2">
                        <label class="form-label">Status</label>
                        <select id="filter-status" class="form-select form-select-sm">
                            <option value="">All</option>
                            {{-- old: <option value="active">Active</option> ; T356: default filter = Active --}}
                            <option value="active" selected>Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="pending">Pending</option>
                            <option value="left">School Left</option>
                            <option value="passed_out">Passed Out</option>
                        </select>
                    </div>
                </div>

                <div class="table-responsive">
                    <table id="example" class="table table-striped table-bordered align-middle" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                {{-- old: <th>#</th> --}}
                                <th class="text-nowrap">
                                    @can('manage-students')
                                    <input type="checkbox" id="select-all-pending" class="form-check-input me-1" title="Select all students in the list">
                                    @endcan
                                    #
                                </th>
                                <th>Profile</th>
                                <th>Full Name</th>
                                <th>Father Name</th>
                                <th>Phone No</th>
                                <th>Admission No</th>
                                <th>Roll No</th>
                                <th>Class</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="student-table-body">
                            @include('admin.students.partials.table_rows', ['enrollments' => $enrollments])
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL WINDOW OPEN KRNE K LIYE -->
<div class="modal fade" id="studentDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Student Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="modal-body-content">
                <div class="text-center">Loading...</div>
            </div>
        </div>
    </div>
</div>

@can('access-student-import')
@include('admin.students.partials.import_modal')
@endcan

@endsection


@push('scripts')
<script>
    $(document).ready(function() {

        // --- 0. TOASTR CONFIGURATION ---
        toastr.options = {
            "closeButton": true,
            "progressBar": true,
            "positionClass": "toast-top-right",
            "timeOut": "6000",
            "showDuration": "300",
            "hideDuration": "1000"
        };

        @if(session('toastr-success'))
        toastr.success("{{ session('toastr-success') }}", "Success");
        @endif

        @if(session('toastr-error'))
        toastr.error("{{ session('toastr-error') }}", "Error");
        @endif

        // --- 1. STUDENT MODAL CLICK EVENT (FIXED: Moved inside ready) ---
        $(document).on('click', '.view-student-btn', function(e) {
            e.preventDefault();

            let studentId = $(this).data('id');
            let modal = $('#studentDetailModal');
            let modalBody = $('#modal-body-content');

            modal.modal('show');
            modalBody.html('<div class="text-center p-3"><div class="spinner-border text-primary" role="status"></div><p>Loading...</p></div>');

            $.ajax({
                url: "{{ url('/students/get-details') }}/" + studentId,
                type: 'GET',
                success: function(response) {
                    modalBody.html(response);
                },
                error: function(xhr) {
                    console.error("AJAX Error:", xhr);
                    modalBody.html('<p class="text-danger text-center">Error: ' + xhr.status + ' - Please check console.</p>');
                }
            });
        });

        // --- CENTRAL FUNCTION: FETCH STUDENTS (UPDATED: keyword added) ---
        function fetchStudents() {
            let data = {
                class_id: $('#filter-class').val(),
                section_id: $('#filter-section').val(),
                group_id: $('#filter-group').val(),
                status: $('#filter-status').val()
            };

            $.ajax({
                url: "{{ route('students.filter') }}",
                method: "GET",
                data: data,
                cache: false,
                success: function(res) {
                    if (res.status === 'success') {
                        if ($.fn.DataTable.isDataTable('#example')) {
                            $('#example').DataTable().clear().destroy();
                        }

                        // Empty result par colspan row DataTables ko tod deta hai; empty tbody do, DataTables khud "No data" dikhayega
                        $('#student-table-body').html(res.count > 0 ? res.html : '');

                        let studentsTable = $('#example').DataTable({
                            "paging": true,
                            "ordering": true,
                            "info": true,
                            "columnDefs": [{
                                "orderable": false,
                                "targets": [0, 1, 8, 9]
                            }]
                        });

                        // ?keyword= link: apply it to the DataTables search box once, right after the first init
                        if (headerKeyword) {
                            studentsTable.search(headerKeyword).draw();
                            headerKeyword = '';
                        }

                        $('#directory-badge').text('Records: ' + res.count);
                        updateBulkApprove(); // T358 R3: rows were re-drawn, nothing ticked
                    }
                },
                error: function(err) {
                    console.error("AJAX Error:", err);
                }
            });
        }

        // --- EXPORT / PDF: build URL with current filters, then navigate ---
        function buildFilterQuery() {
            // T381: current DataTables search text goes along (server: Enrollment::scopeStudentListSearch)
            let tableKeyword = $.fn.DataTable.isDataTable('#example') ? $('#example').DataTable().search() : '';
            return $.param({
                class_id: $('#filter-class').val(),
                section_id: $('#filter-section').val(),
                group_id: $('#filter-group').val(),
                status: $('#filter-status').val(),
                keyword: tableKeyword
            });
        }

        $('#btn-export-excel').on('click', function() {
            window.location.href = "{{ route('students.export_excel') }}?" + buildFilterQuery();
        });

        $('#btn-export-pdf').on('click', function() {
            window.location.href = "{{ route('students.export_pdf') }}?" + buildFilterQuery();
        });

        // Header search link (?keyword=<admission no>): the table is loaded once, then the keyword goes into the DataTables search box (see fetchStudents)
        // Dashboard link (?status=pending): preselect that Status option if it exists (keyword search below still resets it to All)
        let headerStatus = new URLSearchParams(window.location.search).get('status');
        if (headerStatus && $('#filter-status option').filter(function() { return this.value === headerStatus; }).length) {
            $('#filter-status').val(headerStatus);
        }
        let headerKeyword = new URLSearchParams(window.location.search).get('keyword');
        if (headerKeyword) {
            $('#filter-status').val(''); // T356: a searched person may be Pending / School Left, so search in All
            fetchStudents();
        } else {
            // First load: server-rendered rows had no DataTable (controls missing); fetchStudents() inits it with the current filters (Status = Active)
            fetchStudents();
        }

        // T356: status cards set the Status filter and reload the list (Total = All)
        $(document).on('click', '.student-status-card', function() {
            $('#filter-status').val($(this).data('status') || '');
            fetchStudents();
        });

        // --- CENTRAL FUNCTION: LOAD DEPENDENT DROPDOWNS ---
        function loadDependentDropdowns(class_id) {
            $('#filter-section').html('<option value="">Select Section</option>');
            $('#filter-group').html('<option value="">-- Choose Group --</option>');

            if (!class_id) {
                fetchStudents();
                return;
            }

            $.when(
                $.get("/students/get-sections/" + class_id),
                $.get("/students/get-groups/" + class_id)
            ).done(function(sectionRes, groupRes) {
                if (sectionRes[0].status === 'success') {
                    sectionRes[0].data.forEach(s => $('#filter-section').append(`<option value="${s.id}">${s.name}</option>`));
                }
                if (groupRes[0].status === 'success') {
                    groupRes[0].data.forEach(g => $('#filter-group').append(`<option value="${g.id}">${g.name}</option>`));
                }

                // Zaroori: Dropdowns update hone ke baad hi table load karein
                fetchStudents();
            });
        }

        // --- 2. EVENTS: TEENO DROPDOWNS PAR LISTENER ---
        $('#filter-status').change(function() { fetchStudents(); });
        $('#filter-class, #filter-section, #filter-group').change(function() {
            let id = $(this).attr('id');

            if (id === 'filter-class') {
                // Class change hone par pehle dropdowns update karein
                loadDependentDropdowns($(this).val());

                // YAHAN GHALTI THI: Class change hone par table ko bhi update hona chahiye!
                // Lekin dropdowns ke update hone ka wait karna padega, isliye 
                // ise loadDependentDropdowns ke 'success' function ke andar call karein.
            } else {
                // Section ya Group change hone par direct fetchStudents
                fetchStudents();
            }
        });
        // end new code for dropdown

        // --- 2. STATE 1: PENDING ADMISSION ACTIONS ---
        $(document).on('click', '.toggle-status-pending', function(e) {
            e.preventDefault();
            let btn = $(this);
            let actionUrl = btn.data('url');

            Swal.fire({
                title: 'Process Admission Request',
                text: "Do you want to Approve or Reject this pending student profile?",
                icon: 'question',
                showCancelButton: true,
                showDenyButton: true,
                confirmButtonColor: '#28a745',
                denyButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '<i class="fas fa-check me-1"></i> Approve',
                denyButtonText: '<i class="fas fa-times me-1"></i> Reject',
                cancelButtonText: 'Cancel',
                // Existing / imported student: tick = approve without generating fee rows (default OFF)
                input: 'checkbox',
                inputValue: 0,
                inputPlaceholder: 'Do not generate fees (existing / imported student)',
                customClass: {
                    container: 'swal2-override-absolute-display'
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    executeAdmissionStatus(btn, actionUrl, 'approve', result.value === 1);
                } else if (result.isDenied) {
                    executeAdmissionStatus(btn, actionUrl, 'reject', false);
                }
            });
        });

        // Ajax Engine for Pending State Changes
        function executeAdmissionStatus(btn, url, action, skipFees) {
            btn.prop('disabled', true);
            $.ajax({
                url: url,
                type: 'POST',
                data: {
                    _token: '{{ csrf_token() }}',
                    action: action,
                    skip_fees: skipFees ? 1 : 0
                },
                dataType: 'json',
                success: function(res) {
                    // Update Dashboard Counters (Server se aayi hui value)
                    if (res.activeCount !== undefined) $('#active-count').text(res.activeCount);
                    if (res.inactiveCount !== undefined) $('#inactive-count').text(res.inactiveCount);
                    if (res.pendingCount !== undefined) $('#pending-count').text(res.pendingCount);
                    if (res.leftCount !== undefined) $('#left-count').text(res.leftCount);

                    let tdContainer = btn.parent();
                    let toggleRoute = "{{ route('students.status', ':id') }}".replace(':id', btn.data('id'));

                    if (action === 'approve') {
                        toastr.success(res.message);
                        tdContainer.html(`<button type="button" class="btn btn-sm toggle-status-approved btn-outline-success" data-id="${btn.data('id')}" data-url="${toggleRoute}">Active</button>`);
                    } else {
                        toastr.warning(res.message);
                        tdContainer.html(`<button type="button" class="btn btn-sm toggle-status-approved btn-outline-danger" data-id="${btn.data('id')}" data-url="${toggleRoute}">Inactive</button>`);
                    }
                    btn.prop('disabled', false);

                    // Pending filter par approve / reject ke baad row list se hat jaye (table reload, current filters ke saath)
                    if ($('#filter-status').val() === 'pending') {
                        fetchStudents();
                    }
                },
                error: function(xhr) {
                    btn.prop('disabled', false);
                    toastr.error(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : "Update failed.");
                }
            });
        }

        // --- T358 R3: BULK APPROVE (Pending rows only) ---
        // all rows of the table (DataTables keeps only the current page in the DOM, so its row nodes are used)
        function allStudentRows() {
            if ($.fn.DataTable.isDataTable('#example')) {
                return $($('#example').DataTable().rows({ search: 'applied' }).nodes());
            }
            return $('#student-table-body tr');
        }

        function updateBulkApprove() {
            let total = allStudentRows().find('.pending-check').length;
            let checked = allStudentRows().find('.pending-check:checked').length;
            $('#approve-selected-count').text(checked);
            $('#btn-approve-selected').toggleClass('d-none', checked === 0);
            $('#select-all-pending').prop('checked', total > 0 && checked === total);
        }

        $('#select-all-pending').on('change', function() {
            allStudentRows().find('.pending-check').prop('checked', this.checked);
            updateBulkApprove();
        });

        $(document).on('change', '.pending-check', updateBulkApprove);

        $('#btn-approve-selected').on('click', function() {
            let ids = [];
            allStudentRows().find('.pending-check:checked').each(function() {
                ids.push($(this).val());
            });
            if (ids.length === 0) return;
            if (ids.length > 500) {
                toastr.error('You can approve at most 500 students at once. Please select fewer.');
                return;
            }

            Swal.fire({
                title: 'Approve ' + ids.length + ' student(s)?',
                text: 'You are about to approve ' + ids.length + ' student(s). Their logins and their parents\' logins will be activated and the monthly fees will be generated, unless the box below is ticked.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                cancelButtonColor: '#dc3545',
                confirmButtonText: 'Yes, approve',
                cancelButtonText: 'Cancel',
                // Existing / imported students: tick = no fee rows (default OFF)
                input: 'checkbox',
                inputValue: 0,
                inputPlaceholder: 'Do not generate fees (existing / imported student)'
            }).then((result) => {
                if (!result.isConfirmed) return;
                let skipFees = result.value === 1 ? 1 : 0;

                let btn = $('#btn-approve-selected').prop('disabled', true);
                $.ajax({
                    url: "{{ route('students.approve_bulk') }}",
                    type: 'POST',
                    data: { ids: ids, skip_fees: skipFees },
                    dataType: 'json',
                    success: function(res) {
                        if (res.activeCount !== undefined) $('#active-count').text(res.activeCount);
                        if (res.inactiveCount !== undefined) $('#inactive-count').text(res.inactiveCount);
                        if (res.pendingCount !== undefined) $('#pending-count').text(res.pendingCount);
                        if (res.leftCount !== undefined) $('#left-count').text(res.leftCount);

                        if (res.approved > 0) {
                            toastr.success(res.approved + ' student(s) approved.');
                        }
                        if (res.warnings && res.warnings.length > 0) {
                            let wlines = $.map(res.warnings.slice(0, 5), function(s) { return $('<div>').text(s.name + ': ' + s.reason).html(); });
                            if (res.warnings.length > 5) wlines.push('... and ' + (res.warnings.length - 5) + ' more');
                            toastr.warning(wlines.join('<br>'), '', { timeOut: 15000, escapeHtml: false });
                        }
                        if (res.skipped.length > 0) {
                            let lines = $.map(res.skipped.slice(0, 5), function(s) { return $('<div>').text(s.name + ': ' + s.reason).html(); });
                            if (res.skipped.length > 5) lines.push('... and ' + (res.skipped.length - 5) + ' more');
                            toastr.warning(res.skipped.length + ' skipped.<br>' + lines.join('<br>'), '', { timeOut: 10000, escapeHtml: false });
                        }
                        fetchStudents(); // reload the list with the current filters
                    },
                    error: function(xhr) {
                        let msg = 'Bulk approve failed.';
                        if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                        toastr.error(msg);
                    },
                    complete: function() {
                        btn.prop('disabled', false);
                    }
                });
            });
        });

        // --- 3. STATE 2 & 3: STANDARD APPROVED TOGGLE INTERACTION ---
        $(document).on('click', '.toggle-status-approved', function(e) {
            e.preventDefault();
            let btn = $(this);
            btn.prop('disabled', true);

            $.ajax({
                url: btn.data('url'),
                type: 'POST',
                data: {
                    _token: '{{ csrf_token() }}'
                },
                dataType: 'json',
                success: function(res) {
                    // Update Dashboard Counters (Server se aayi hui value)
                    if (res.activeCount !== undefined) $('#active-count').text(res.activeCount);
                    if (res.inactiveCount !== undefined) $('#inactive-count').text(res.inactiveCount);
                    if (res.pendingCount !== undefined) $('#pending-count').text(res.pendingCount);
                    if (res.leftCount !== undefined) $('#left-count').text(res.leftCount);

                    // Button UI Update
                    if (res.status == 1) {
                        btn.removeClass('btn-outline-danger').addClass('btn-outline-success').text('Active');
                    } else {
                        btn.removeClass('btn-outline-success').addClass('btn-outline-danger').text('Inactive');
                    }
                    toastr.success(res.message);
                    btn.prop('disabled', false);

                    // T401: under a Status filter (Active / Inactive etc.) the row must leave the list after the toggle
                    if ($('#filter-status').val()) {
                        fetchStudents();
                    }
                },
                error: function(xhr) {
                    btn.prop('disabled', false);
                    toastr.error(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : "Sync failed.");
                }
            });
        });

        // --- 4. HARD DELETION CONFIRMATION MATRIX ---
        $(document).on('click', '.delete-btn', function(e) {
            e.preventDefault();
            let link = $(this).attr("href");

            Swal.fire({
                // title: 'Are you sure?',
                // text: "Student records and user system accounts will be permanently wiped out!",
                title: 'Move to Trash?',
                text: "This student will be moved to the Trash Bin. You can restore it from the Trash Bin later.",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                // confirmButtonText: 'Yes, Delete it!'
                confirmButtonText: 'Yes, move to trash!'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = link;
                }
            });
        });
    });
</script>
@endpush