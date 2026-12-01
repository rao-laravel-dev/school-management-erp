@extends($current_layout)

@section('content')

{{-- Breadcrumb --}}
<x-breadcrumb :items="[
    ['label' => 'Academic', 'url' => '#'],
    ['label' => 'Class Management', 'url' => route('classes.index')],
]" />

<!-- Status Cards -->
<div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 mb-3 align-items-center">
    <div class="col">
        <div class="card border shadow-none radius-10 mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small fw-normal">Total Classes</p>
                        <h4 class="my-0 text-primary fw-bold">{{ $classes->count() }}</h4>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-primary text-primary ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-graduation'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col">
        <div class="card border shadow-none radius-10 mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small fw-normal">Active Classes</p>
                        <h4 class="my-0 text-success fw-bold" id="active-count">{{ $classes->where('status', 1)->count() }}</h4>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-success text-success ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-check-shield'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col">
        <div class="card border shadow-none radius-10 mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small fw-normal">Inactive Classes</p>
                        <h4 class="my-0 text-danger fw-bold" id="inactive-count">{{ $classes->where('status', 0)->count() }}</h4>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-danger text-danger ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-error'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col text-end ms-auto d-flex justify-content-end gap-2">
        @can('manage-academics')
        <button type="button" class="btn btn-sm btn-success px-3" data-bs-toggle="modal" data-bs-target="#addClassModal" title="Add Class">
            <i class='bx bx-plus-circle'></i><span class="btn-text ms-1">Add Class</span>
        </button>
        @endcan
    </div>
</div>

<div class="row">
    <div class="col-xl">
        <div class="card border shadow-none radius-10">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 bg-transparent">
                <h5 class="mb-0 fw-bold text-primary">School Classes List</h5>

                <div class="d-flex align-items-center gap-2">
                    <x-table-actions
                        :excelRoute="route('classes.export_excel')"
                        :pdfRoute="route('classes.export_pdf')"
                        :importModal="auth()->user()->can('manage-academics') ? '#importClassModal' : null" />
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table id="example" class="table table-striped table-bordered align-middle" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th width="5%">#</th>
                                <th width="15%">Class Name</th>
                                <th width="15%">Assigned Sections</th>
                                <th width="10%">Code</th>
                                <th width="10%">Subject Prefix</th>
                                <th width="10%">Numeric</th>
                                <th width="10%">Students</th>
                                <th width="10%">Status</th>
                                <th width="15%">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($classes as $key => $item)
                            <tr>
                                <td>{{ $key + 1 }}</td>
                                <td>
                                    <div class="fw-bold text-primary">{{ $item->name }}</div>
                                </td>
                                <td>
                                    @if($item->mappedSections && $item->mappedSections->isNotEmpty())
                                    @foreach($item->mappedSections as $section)
                                    <span class="badge bg-success me-1 mb-1">{{ $section->name }}</span>
                                    @endforeach
                                    @else
                                    <span class="text-muted small">No sections</span>
                                    @endif
                                </td>
                                <td><span class="badge bg-light-info text-info border border-info px-3">{{ $item->class_code }}</span></td>
                                <td>
                                    @if($item->subject_prefix)
                                    <span class="badge bg-light-secondary text-secondary border px-3">{{ $item->subject_prefix }}</span>
                                    @else
                                    <span class="text-muted small">Not set</span>
                                    @endif
                                </td>
                                <td>{{ $item->numeric_name }}</td>
                                <td><span class="badge bg-info text-dark">{{ $item->enrollments_count }}</span></td>
                                <td>
                                    <button type="button"
                                        class="btn btn-sm toggle-status {{ $item->status == 1 ? 'btn-outline-success' : 'btn-outline-danger' }}"
                                        data-url="{{ route('classes.status', $item->id) }}">
                                        {{ $item->status == 1 ? 'Active' : 'Inactive' }}
                                    </button>
                                </td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <a href="{{ route('school_class_section.index', ['class_id' => $item->id]) }}"
                                            class="btn btn-sm btn-outline-info" title="Assign Sections">
                                            <i class="bx bx-list-check"></i>
                                        </a>
                                        @can('manage-academics')
                                        <button type="button" class="btn btn-sm btn-outline-primary edit-btn"
                                            data-url="{{ route('classes.edit', $item->id) }}" title="Edit">
                                            <i class="bx bx-edit"></i>
                                        </button>
                                        <a href="{{ route('classes.delete', $item->id) }}" class="btn btn-sm btn-outline-danger delete-btn" title="Delete">
                                            <i class="bx bx-trash"></i>
                                        </a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@can('manage-academics')
<x-import-modal
    id="importClassModal"
    title="Import Classes"
    :templateRoute="route('classes.import_template')"
    :actionRoute="route('classes.import_excel')" />
@endcan

@include('admin.classes.modals')

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        if (!$.fn.DataTable.isDataTable('#example')) {
            $('#example').DataTable({
                pageLength: 10,
                lengthMenu: [
                    [10, 25, 50, 100, -1],
                    [10, 25, 50, 100, 'All']
                ],
                ordering: true,
                order: [], // server order (newest first) rakho
                language: { emptyTable: 'No classes found.' }
            });
        }

        // AJAX error text: 419 session, 403 permission, warna server message
        function ajaxErrorMessage(xhr) {
            if (xhr.status === 419) return 'Session expired. Please reload the page and try again.';
            if (xhr.status === 403) return 'You are not allowed to do this.';
            if (xhr.responseJSON && xhr.responseJSON.message) return xhr.responseJSON.message;
            return 'Something went wrong! (' + xhr.status + ')';
        }

        toastr.options = {
            "closeButton": true,
            "progressBar": true,
            "positionClass": "toast-top-right",
            "timeOut": "5000"
        };

        // session('message') toastr layout khud dikhata hai — yahan dobara nahi (warna 2x)


        @if(session('toastr-success'))
        toastr.success(@json(session('toastr-success')));
        @endif

        // --- INLINE FIELD ERRORS (422): field ke neeche error text, toastr list ke sath ---
        function clearFieldErrors(form) {
            form.find('.is-invalid').removeClass('is-invalid');
            form.find('.invalid-feedback').remove();
        }

        function showFieldErrors(form, errors) {
            clearFieldErrors(form);
            $.each(errors, function(key, val) {
                let input = form.find('[name="' + key + '"]').first();
                if (input.length) {
                    input.addClass('is-invalid');
                    input.after($('<div class="invalid-feedback"></div>').text(val[0]));
                }
            });
        }

        // Field change/input par us ka error hata do; modal band ho to sab saaf
        $('#addClassModal, #editClassModal').on('input change', '.is-invalid', function() {
            $(this).removeClass('is-invalid').nextAll('.invalid-feedback').first().remove();
        });
        $('#addClassModal, #editClassModal').on('hidden.bs.modal', function() {
            clearFieldErrors($(this).find('form'));
        });

        // --- AUTO-FILL: Numeric -> Class Code + Subject Prefix (editable); Name -> Numeric ---
        // Pre-primary (same as seeder): Montessori -4, Nursery -3, Prep -2, KG-1 -1, KG-2 0
        const PRE_PRIMARY = {
            '-4': ['MONT', 'MT'],
            '-3': ['NUR', 'NR'],
            '-2': ['PRP', 'PR'],
            '-1': ['KG1', 'K1'],
            '0': ['KG2', 'K2']
        };

        // Programmatic fill ke baad field ka red state bhi saaf
        function setAuto(input, value) {
            input.val(value).removeClass('is-invalid').nextAll('.invalid-feedback').first().remove();
        }

        function numericFromName(name) {
            let n = $.trim(name).toLowerCase().replace(/\s+/g, ' ');
            if (n === 'montessori') return -4;
            if (n === 'nursery') return -3;
            if (n === 'prep') return -2;
            if (/^kg[ -]?1$/.test(n)) return -1;
            if (/^kg[ -]?2$/.test(n)) return 0;
            let m = n.match(/(\d+)\s*$/); // Class 4, Grade 10
            return m ? parseInt(m[1], 10) : null;
        }

        // roll code (jaisa SchoolClass::rollCodeFromNumeric): >=1 -> 01.., -4..0 -> 91..95
        function rollCode(n) {
            let code = n >= 1 ? n : 95 + n;
            return (code >= 1 && code <= 99) ? (code < 10 ? '0' + code : String(code)) : '';
        }

        // prefix: ('add' | 'edit'), onlyEmpty: edit modal mein sirf khali fields bharo
        function fillFromNumeric(prefix, onlyEmpty) {
            let numInput = $('#' + prefix + '_numeric_name');
            let code = $('#' + prefix + '_class_code');
            let pre = $('#' + prefix + '_subject_prefix');
            let raw = $.trim(numInput.val());
            let hint = $('#' + prefix + '_roll_hint');
            if (raw === '' || isNaN(parseInt(raw, 10))) { hint.text(''); return; }
            let n = parseInt(raw, 10);
            let rc = rollCode(n);
            hint.text(rc ? 'Roll code: ' + rc : '');
            let c = null, p = null;
            if (n >= 1 && n <= 99) {
                c = String(n);
                p = n < 10 ? '0' + n : String(n);
            } else if (PRE_PRIMARY[String(n)]) {
                c = PRE_PRIMARY[String(n)][0];
                p = PRE_PRIMARY[String(n)][1];
            }
            if (c === null) return; // baqi values user khud likhe
            if (!(onlyEmpty && $.trim(code.val()) !== '' ) && !code.data('touched')) setAuto(code, c);
            if (!(onlyEmpty && $.trim(pre.val()) !== '' ) && !pre.data('touched')) setAuto(pre, p);
        }

        // user ne khud type kiya = touched (programmatic val() event nahi deta)
        $('#add_numeric_name, #add_class_code, #add_subject_prefix, #edit_numeric_name, #edit_class_code, #edit_subject_prefix').on('input', function() {
            $(this).data('touched', true);
        });

        $('#add_name').on('input', function() {
            let num = $('#add_numeric_name');
            if (!num.data('touched')) {
                let n = numericFromName($(this).val());
                if (n !== null) {
                    setAuto(num, n);
                    fillFromNumeric('add', false);
                }
            }
        });
        $('#add_numeric_name').on('input', function() { fillFromNumeric('add', false); });

        // Edit: purani class ki values chup-chaap nahi badalti; sirf khali field bharta hai
        $('#edit_name').on('input', function() {
            let num = $('#edit_numeric_name');
            if ($.trim(num.val()) === '') {
                let n = numericFromName($(this).val());
                if (n !== null) {
                    setAuto(num, n);
                    fillFromNumeric('edit', true);
                }
            }
        });
        $('#edit_numeric_name').on('input', function() { fillFromNumeric('edit', true); });

        $('#addClassModal').on('show.bs.modal', function() {
            $('#addClassForm')[0].reset();
            $('#add_numeric_name, #add_class_code, #add_subject_prefix').removeData('touched');
            $('#add_roll_hint').text('');
        });

        // --- ADD CLASS ---
        $('#addClassForm').on('submit', function(e) {
            e.preventDefault();
            let form = $(this);

            $.ajax({
                url: form.attr('action'),
                type: 'POST',
                data: form.serialize(),
                success: function(res) {
                    toastr.success(res.message);
                    $('#addClassModal').modal('hide');
                    setTimeout(() => location.reload(), 800);
                },
                error: function(xhr) {
                    if (xhr.status === 422) {
                        let errors = xhr.responseJSON.errors;
                        let first = '';
                        $.each(errors, function(key, val) {
                            if (!first) first = val[0]; // sirf pehla error, ek hi toastr
                        });
                        showFieldErrors(form, errors);
                        toastr.error(first, 'Validation Error!');
                    } else {
                        toastr.error(ajaxErrorMessage(xhr));
                    }
                }
            });
        });

        // --- EDIT: load data into modal ---
        $(document).on('click', '.edit-btn', function() {
            let url = $(this).data('url');

            $.ajax({
                url: url,
                type: 'GET',
                success: function(data) {
                    $('#edit_id').val(data.id);
                    $('#edit_name').val(data.name);
                    $('#edit_numeric_name').val(data.numeric_name);
                    $('#edit_class_code').val((data.class_code || '').replace(/^CLS-/, '')); // CLS-MONT -> MONT
                    $('#edit_subject_prefix').val(data.subject_prefix || '');
                    $('#edit_has_subjects').prop('checked', data.has_subjects == 1);
                    $('#edit_description').val(data.description);
                    $('#edit_status').prop('checked', data.status == 1);
                    $('#edit_numeric_name, #edit_class_code, #edit_subject_prefix').removeData('touched');
                    $('#edit_roll_hint').text(data.numeric_name !== null && data.numeric_name !== '' && rollCode(parseInt(data.numeric_name, 10)) ? 'Roll code: ' + rollCode(parseInt(data.numeric_name, 10)) : '');

                    // FIX: route pattern ke mutabiq sahi URL banayein
                    $('#editClassForm').attr('action', "{{ url('classes/update') }}/" + data.id);
                    $('#editClassModal').modal('show');
                },
                error: function(xhr) {
                    toastr.error(ajaxErrorMessage(xhr));
                }
            });
        });

        // --- UPDATE CLASS ---
        $('#editClassForm').on('submit', function(e) {
            e.preventDefault();
            let form = $(this);

            $.ajax({
                url: form.attr('action'),
                type: 'POST',
                data: form.serialize(), // <-- '&_method=PUT' hata diya
                success: function(res) {
                    toastr.success(res.message);
                    $('#editClassModal').modal('hide');
                    setTimeout(() => location.reload(), 800);
                },
                error: function(xhr) {
                    if (xhr.status === 422) {
                        let errors = xhr.responseJSON.errors;
                        let first = '';
                        $.each(errors, function(key, val) {
                            if (!first) first = val[0]; // sirf pehla error, ek hi toastr
                        });
                        showFieldErrors(form, errors);
                        toastr.error(first, 'Validation Error!');
                    } else {
                        toastr.error(ajaxErrorMessage(xhr));
                    }
                }
            });
        });

        // --- STATUS TOGGLE ---
        $(document).on('click', '.toggle-status', function(e) {
            e.preventDefault();
            let btn = $(this);

            $.ajax({
                url: btn.data('url'),
                type: 'GET',
                success: function(response) {
                    let activeCount = parseInt($('#active-count').text());
                    let inactiveCount = parseInt($('#inactive-count').text());

                    if (response.status == 1) {
                        btn.removeClass('btn-danger').addClass('btn-success').text('Active');
                        $('#active-count').text(activeCount + 1);
                        $('#inactive-count').text(Math.max(0, inactiveCount - 1));
                        toastr.success(response.message);
                    } else {
                        btn.removeClass('btn-success').addClass('btn-danger').text('Inactive');
                        $('#active-count').text(Math.max(0, activeCount - 1));
                        $('#inactive-count').text(inactiveCount + 1);
                        toastr.error(response.message);
                    }
                },
                error: function(xhr) {
                    toastr.error(ajaxErrorMessage(xhr));
                }
            });
        });

        // --- DELETE ---
        $(document).on('click', '.delete-btn', function(e) {
            e.preventDefault();
            let link = $(this).attr("href");

            Swal.fire({
                title: 'Are you sure?',
                text: "Removing this class might affect associated students and sections!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Yes, delete it!'
            }).then((result) => {
                if (result.isConfirmed) window.location.href = link;
            });
        });
    });
</script>
@endpush