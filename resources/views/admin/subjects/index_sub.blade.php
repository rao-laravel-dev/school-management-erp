@extends($current_layout)
@section('content')

{{-- Breadcrumb --}}
<x-breadcrumb :items="[
    ['label' => 'Academic', 'url' => '#'],
    ['label' => 'Subjects', 'url' => route('subjects.index')],
]" />

<!-- Status Cards & Add Button Row -->
<div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 mb-3 align-items-center">

    <!-- Total Subjects Card -->
    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-primary shadow-sm mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">Total Subjects</p>
                        <h5 class="my-0 text-primary fw-bold">{{ $subjects->count() }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-primary text-primary ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-book-open'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Active Subjects Card -->
    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-success shadow-sm mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">Active</p>
                        <h5 class="my-0 text-success fw-bold" id="active-count">{{ $subjects->where('status', 1)->count() }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-success text-success ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-check-shield'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Inactive Subjects Card -->
    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-danger shadow-sm mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">Inactive</p>
                        <h5 class="my-0 text-danger fw-bold" id="inactive-count">{{ $subjects->where('status', 0)->count() }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-danger text-danger ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-x-circle'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Button -->
    <div class="col text-end ms-auto">
        <button type="button" class="btn btn-sm btn-success px-3" data-bs-toggle="modal" data-bs-target="#addSubjectModal" title="Add Subject">
            <i class='bx bx-plus-circle'></i><span class="btn-text ms-1">Add Subject</span>
        </button>
    </div>

</div>

<div class="row">
    <div class="col-xl">
        <div class="card radius-10">
            <div class="card-header d-flex justify-content-between align-items-center bg-transparent">
                <h5 class="mb-0">Subjects List</h5>
                <span class="badge bg-primary">Records: {{ $subjects->count() }}</span>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table id="example" class="table table-striped table-bordered align-middle" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Subject Name</th>
                                <th>Code</th>
                                <th>Class</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($subjects as $key => $item)
                            <tr>
                                <td>{{ $key + 1 }}</td>

                                <!-- Subject Name: Model Attribute getter ki wajah se Ucwords hoga -->
                                <td>
                                    <div class="fw-bold text-dark dark-readable">{{ $item->name }}</div>
                                </td>

                                <!-- Subject Code: Model Attribute getter ki wajah se auto-uppercase hoga -->
                                <td><span class="badge bg-light-secondary text-secondary border">{{ $item->subject_code }}</span></td>

                                <!-- Class Column: Many-to-Many logic yahan aayega -->
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        @if($item->school_class->isNotEmpty())
                                        @foreach($item->school_class as $class)
                                        <span class="badge bg-light-info text-info border border-info px-2">
                                            {{ $class->name }}@if($class->pivot->subject_code) · {{ $class->pivot->subject_code }}@endif @if($class->pivot->group_id) · {{ $groupCodes[$class->pivot->group_id] ?? '' }}@endif
                                        </span>
                                        @endforeach
                                        @else
                                        <span class="text-muted small italic">Not Assigned</span>
                                        @endif
                                    </div>
                                </td>

                                <td>
                                    <button type="button"
                                        class="btn btn-sm toggle-status {{ $item->status == 1 ? 'btn-outline-success' : 'btn-outline-danger' }}"
                                        data-url="{{ route('subjects.status', $item->id) }}">
                                        {{ $item->status == 1 ? 'Active' : 'Inactive' }}
                                    </button>
                                </td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-primary edit-btn"
                                            data-url="{{ route('subjects.edit', $item->id) }}" title="Edit">
                                            <i class="bx bx-edit"></i>
                                        </button>
                                        @can('manage-academics')
                                        <a href="{{ route('subjects.delete', $item->id) }}" class="btn btn-sm btn-outline-danger" id="delete" title="Delete">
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

@include('admin.subjects.modals')

@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    $(document).ready(function() {
        if (!$.fn.DataTable.isDataTable('#example')) {
            $('#example').DataTable({
                "pageLength": 10,
                "ordering": true,
                "order": [], // server order (newest first) rakho
                "language": { "emptyTable": "No subjects found." }
            });
        }

        // --- ADD / EDIT MODALS (AJAX, same pattern as Classes) ---
        function ajaxErrorMessage(xhr) {
            if (xhr.status === 419) return 'Session expired. Please reload the page and try again.';
            if (xhr.status === 403) return 'You are not allowed to do this.';
            if (xhr.responseJSON && xhr.responseJSON.message) return xhr.responseJSON.message;
            return 'Something went wrong! (' + xhr.status + ')';
        }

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
        $('#addSubjectModal, #editSubjectModal').on('input change', '.is-invalid', function() {
            $(this).removeClass('is-invalid').nextAll('.invalid-feedback').first().remove();
        });
        $('#addSubjectModal, #editSubjectModal').on('hidden.bs.modal', function() {
            clearFieldErrors($(this).find('form'));
        });
        $('#addSubjectModal').on('show.bs.modal', function() {
            $('#addSubjectForm')[0].reset();
        });

        function submitSubjectForm(form, modal) {
            $.ajax({
                url: form.attr('action'),
                type: 'POST',
                data: form.serialize(),
                dataType: 'json',
                success: function(res) {
                    toastr.success(res.message);
                    $(modal).modal('hide');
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
        }

        $('#addSubjectForm').on('submit', function(e) {
            e.preventDefault();
            submitSubjectForm($(this), '#addSubjectModal');
        });
        $('#editSubjectForm').on('submit', function(e) {
            e.preventDefault();
            submitSubjectForm($(this), '#editSubjectModal');
        });

        // --- EDIT: load data into modal ---
        $(document).on('click', '.edit-btn', function() {
            $.ajax({
                url: $(this).data('url'),
                type: 'GET',
                dataType: 'json',
                success: function(data) {
                    $('#edit_sub_name').val(data.name);
                    $('#edit_sub_type').val(data.type);
                    $('#edit_sub_description').val(data.description);
                    $('#edit_sub_status').prop('checked', data.status == 1);
                    $('#editSubjectForm').attr('action', "{{ url('subjects/update') }}/" + data.id);
                    $('#editSubjectModal').modal('show');
                },
                error: function(xhr) {
                    toastr.error(ajaxErrorMessage(xhr));
                }
            });
        });

        // AJAX Status Toggle for Subjects
        $(document).on('click', '.toggle-status', function(e) {
            e.preventDefault();
            let btn = $(this);
            $.ajax({
                url: btn.data('url'),
                type: 'GET',
                success: function(res) {
                    let activeElem = $('#active-count');
                    let inactiveElem = $('#inactive-count');
                    let activeCount = parseInt(activeElem.text());
                    let inactiveCount = parseInt(inactiveElem.text());

                    if (res.status == 1) {
                        btn.removeClass('btn-danger').addClass('btn-success').text('Active');
                        activeElem.text(activeCount + 1);
                        inactiveElem.text(Math.max(0, inactiveCount - 1));
                        toastr.success(res.message);
                    } else {
                        btn.removeClass('btn-success').addClass('btn-danger').text('Inactive');
                        activeElem.text(Math.max(0, activeCount - 1));
                        inactiveElem.text(inactiveCount + 1);
                        toastr.error(res.message);
                    }
                },
                error: function(xhr) {
                    toastr.error(xhr.status === 419 ? 'Session expired. Please reload the page and try again.' : (xhr.status === 403 ? 'You are not allowed to do this.' : 'Something went wrong! (' + xhr.status + ')'));
                }
            });
        });

        // SweetAlert Delete
        $(document).on('click', '#delete', function(e) {
            e.preventDefault();
            let link = $(this).attr("href");
            Swal.fire({
                title: 'Are you sure?',
                text: "Deleting this subject might affect related marks/exams!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Yes, delete it!'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = link;
                }
            });
        });
    });
</script>
@endpush