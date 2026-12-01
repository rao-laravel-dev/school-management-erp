@extends($current_layout)
@section('content')

{{-- Breadcrumb --}}
<x-breadcrumb :items="[
    ['label' => 'Academic', 'url' => '#'],
    ['label' => 'Class Subjects', 'url' => route('school-class-subjects.index')],
]" />

<!-- Status Cards & Add Button Row -->
<div class="row g-3 mb-4 align-items-center">
    <div class="col-12 col-md-4 col-xl-3">
        <div class="card radius-10 border-start border-0 border-3 border-primary shadow-sm mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">Total Configurations</p>
                        <h5 class="my-0 text-primary fw-bold">{{ $classes->count() }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-primary text-primary ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-book-open'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-4 col-xl-3">
        <div class="card radius-10 border-start border-0 border-3 border-success shadow-sm mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">Active Status</p>
                        <h5 class="my-0 text-success fw-bold" id="active-count">{{ $classes->where('status', 1)->count() }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-success text-success ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-check-shield'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-4 col-xl-3">
        <div class="card radius-10 border-start border-0 border-3 border-danger shadow-sm mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">Inactive Status</p>
                        <h5 class="my-0 text-danger fw-bold" id="inactive-count">{{ $classes->where('status', 0)->count() }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-danger text-danger ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-x-circle'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-3 text-xl-end text-start">
        <button type="button" class="btn btn-sm btn-success px-3" data-bs-toggle="modal" data-bs-target="#addClassSubjectModal" title="Assign Subjects">
            <i class='bx bx-plus-circle'></i><span class="btn-text ms-1">Assign Subjects</span>
        </button>
    </div>
</div>

<div class="row">
    <div class="col-xl">
        <div class="card radius-10">
            <div class="card-header d-flex justify-content-between align-items-center bg-transparent">
                <h5 class="mb-0">Class Subject List</h5>
                <span class="badge bg-primary">Records: {{ $classes->count() }}</span>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table id="example" class="table table-striped table-bordered align-middle" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th>S.No</th>
                                <th>Class Name</th>
                                <th>Assigned Subjects</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($classes as $key => $item)
                            <tr>
                                <td>{{ $key + 1 }}</td>
                                <td>
                                    <div class="fw-bold text-dark dark-readable">{{ $item->name }}</div>
                                    @if($item->subject_prefix)
                                    <small class="text-secondary">Prefix: {{ $item->subject_prefix }}</small>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        @if($item->subjects->isNotEmpty())
                                            @foreach($item->subjects as $subject)
                                            <span class="badge bg-light-info text-info border border-info px-2 py-1">
                                                {{ $subject->name }}
                                                @if($subject->pivot->subject_code)
                                                <span class="fw-bold">· {{ $subject->pivot->subject_code }}</span>
                                                @endif
                                                <small class="text-secondary">({{ $subject->type }}@if($subject->pivot->group_id) · {{ $groupCodes[$subject->pivot->group_id] ?? '' }}@endif)</small>
                                            </span>
                                            @endforeach
                                        @else
                                            <span class="text-muted small fst-italic">No Subjects Linked</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <a href="javascript:void(0);"
                                        class="btn btn-sm toggle-status {{ $item->status == 1 ? 'btn-outline-success' : 'btn-outline-danger' }}"
                                        data-url="{{ route('school-class-subjects.status', $item->id) }}">
                                        {{ $item->status == 1 ? 'Active' : 'Inactive' }}
                                    </a>
                                </td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-primary edit-btn"
                                            data-url="{{ route('school-class-subjects.edit', $item->id) }}" title="Edit Assignment">
                                            <i class="bx bx-edit"></i>
                                        </button>

                                        @can('manage-academics')
                                        <a href="{{ route('school-class-subjects.delete', $item->id) }}" class="btn btn-sm btn-outline-danger" id="delete" title="Remove Assignment">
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

@include('admin.school_class_subject.modals')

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
                "language": { "emptyTable": "No class subjects found." }
            });
        }

        // --- ADD / EDIT MODALS (AJAX, same pattern as Classes) ---
        function ajaxErrorMessage(xhr) {
            if (xhr.status === 419) return 'Session expired. Please reload the page and try again.';
            if (xhr.status === 403) return 'You are not allowed to do this.';
            if (xhr.responseJSON && xhr.responseJSON.message) return xhr.responseJSON.message;
            return 'Something went wrong! (' + xhr.status + ')';
        }

        // error key 'subject_codes.12' -> input name subject_codes[12]; array fields: class_id -> class_id[]
        function fieldFor(form, key) {
            let parts = key.split('.');
            // plain key jiska checkbox box ho (subject_ids): error box ke neeche, pehle checkbox ke sath nahi
            let box = form.find('[data-field="' + key + '"]').first();
            if (parts.length === 1 && box.length) return box;
            let name = parts[0];
            for (let i = 1; i < parts.length; i++) name += '[' + parts[i] + ']';
            let input = form.find('[name="' + name + '"], [name="' + name + '[]"]').first();
            if (input.length) return input;
            return form.find('[data-field="' + parts[0] + '"]').first(); // checkbox box
        }

        function clearFieldErrors(form) {
            form.find('.is-invalid').removeClass('is-invalid');
            form.find('.border-danger').removeClass('border-danger');
            form.find('.cs-feedback').remove();
        }

        function showFieldErrors(form, errors) {
            clearFieldErrors(form);
            $.each(errors, function(key, val) {
                let field = fieldFor(form, key);
                if (!field.length) return;
                if (field.is('[data-field]')) {
                    field.addClass('border-danger');
                    field.after($('<div class="cs-feedback text-danger small"></div>').text(val[0]));
                } else {
                    field.addClass('is-invalid');
                    field.after($('<div class="cs-feedback invalid-feedback"></div>').text(val[0]));
                }
            });
        }

        // Field change/input par us ka error hata do (checkbox box ho to us box ka)
        $('#addClassSubjectModal, #editClassSubjectModal').on('input change', '.is-invalid', function() {
            $(this).removeClass('is-invalid').nextAll('.cs-feedback').first().remove();
        });
        $('#addClassSubjectModal, #editClassSubjectModal').on('change input', '[data-field] input', function() {
            let box = $(this).closest('[data-field]');
            if (box.hasClass('border-danger')) {
                box.removeClass('border-danger').next('.cs-feedback').remove();
            }
        });
        $('#addClassSubjectModal, #editClassSubjectModal').on('hidden.bs.modal', function() {
            clearFieldErrors($(this).find('form'));
        });
        $('#addClassSubjectModal').on('show.bs.modal', function() {
            $('#addClassSubjectForm')[0].reset();
        });

        // Select all (Add / Edit)
        $('#add_cs_all').on('change', function() {
            $('.add-cs-subject').prop('checked', this.checked);
        });
        $('#edit_cs_all').on('change', function() {
            $('.edit-cs-subject').prop('checked', this.checked);
        });
        $(document).on('change', '.add-cs-subject', function() {
            $('#add_cs_all').prop('checked', $('.add-cs-subject:checked').length === $('.add-cs-subject').length);
        });
        $(document).on('change', '.edit-cs-subject', function() {
            $('#edit_cs_all').prop('checked', $('.edit-cs-subject:checked').length === $('.edit-cs-subject').length);
        });

        function submitClassSubjectForm(form, modal) {
            $.ajax({
                url: form.attr('action'),
                type: 'POST',
                data: form.serialize(),
                dataType: 'json',
                success: function(res) {
                    toastr[res.type || 'success'](res.message);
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

        $('#addClassSubjectForm').on('submit', function(e) {
            e.preventDefault();
            submitClassSubjectForm($(this), '#addClassSubjectModal');
        });
        $('#editClassSubjectForm').on('submit', function(e) {
            e.preventDefault();
            submitClassSubjectForm($(this), '#editClassSubjectModal');
        });

        // --- EDIT: load data into modal ---
        $(document).on('click', '.edit-btn', function() {
            $.ajax({
                url: $(this).data('url'),
                type: 'GET',
                dataType: 'json',
                success: function(data) {
                    $('#edit_cs_class_id').val(data.class.id);
                    $('#edit_cs_group_id').val(data.group_id || '');
                    $('#edit_cs_class_name').val(data.class.name);
                    if (data.affected.length > 1) {
                        $('#edit_cs_affected').text('This update also applies to: ' + data.affected.join(', ')).removeClass('d-none');
                    } else {
                        $('#edit_cs_affected').addClass('d-none').text('');
                    }
                    $('.edit-cs-subject').each(function() {
                        $(this).prop('checked', $.inArray(parseInt($(this).val(), 10), data.assigned) !== -1);
                    });
                    $('.edit-cs-code').each(function() {
                        let id = $(this).attr('id').replace('edit_cs_code_', '');
                        $(this).val(data.codes[id] || '').attr('placeholder', data.class.subject_prefix ? 'Auto' : 'Set class prefix');
                    });
                    $('#edit_cs_all').prop('checked', $('.edit-cs-subject:checked').length === $('.edit-cs-subject').length && $('.edit-cs-subject').length > 0);
                    $('#editClassSubjectForm').attr('action', "{{ url('school-class-subjects/update') }}/" + data.class.id);
                    $('#editClassSubjectModal').modal('show');
                },
                error: function(xhr) {
                    toastr.error(ajaxErrorMessage(xhr));
                }
            });
        });

        // AJAX Status Toggle
        $(document).on('click', '.toggle-status', function(e) {
            e.preventDefault();
            let btn = $(this);
            
            $.ajax({
                url: btn.data('url'),
                type: 'GET',
                success: function(res) {
                    let activeElem = $('#active-count');
                    let inactiveElem = $('#inactive-count');
                    
                    let activeCount = parseInt(activeElem.text()) || 0;
                    let inactiveCount = parseInt(inactiveElem.text()) || 0;

                    if (res.status == 1) {
                        btn.removeClass('btn-outline-danger btn-danger').addClass('btn-outline-success').text('Active');
                        activeElem.text(activeCount + 1);
                        inactiveElem.text(Math.max(0, inactiveCount - 1));
                        toastr.success(res.message);
                    } else {
                        btn.removeClass('btn-outline-success btn-success').addClass('btn-outline-danger').text('Inactive');
                        activeElem.text(Math.max(0, activeCount - 1));
                        inactiveElem.text(inactiveCount + 1);
                        toastr.error(res.message);
                    }
                },
                error: function() {
                    toastr.error('Something went wrong!');
                }
            });
        });

        // SweetAlert Delete Confirmation
        $(document).on('click', '#delete', function(e) {
            e.preventDefault();
            let link = $(this).attr("href");
            Swal.fire({
                title: 'Are you sure?',
                text: "Removing this mapping will detach all assigned subjects from this class!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Yes, remove it!'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = link;
                }
            });
        });
    });
</script>
@endpush