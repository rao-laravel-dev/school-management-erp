@extends($current_layout)
@section('content')

{{-- Breadcrumb --}}
<x-breadcrumb :items="[
    ['label' => 'Academic', 'url' => '#'],
    ['label' => 'Sections', 'url' => route('sections.index')],
]" />

<div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 mb-3 align-items-center">

    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-primary shadow-sm mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">Total Sections</p>
                        <h5 class="my-0 text-primary fw-bold">{{ $sections->count() }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-primary text-primary ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-layer'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-success shadow-sm mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small">Active</p>
                        <h5 class="my-0 text-success fw-bold" id="active-count">{{ $sections->where('status', 1)->count() }}</h5>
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
                        <h5 class="my-0 text-danger fw-bold" id="inactive-count">{{ $sections->where('status', 0)->count() }}</h5>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-danger text-danger ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-error'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col text-end ms-auto">
        <button type="button" class="btn btn-sm btn-success px-3" data-bs-toggle="modal" data-bs-target="#addSectionModal" title="Add Section">
            <i class='bx bx-plus-circle'></i><span class="btn-text ms-1">Add Section</span>
        </button>
    </div>

</div>

<div class="row">
    <div class="col-xl">
        <div class="card radius-10">
            <div class="card-header d-flex justify-content-between align-items-center bg-transparent">
                <h5 class="mb-0">Sections List</h5>
                <span class="badge bg-primary">Records: {{ $sections->count() }}</span>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table id="example" class="table table-striped table-bordered align-middle" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Code</th>
                                <th>Section</th>
                                <th>Capacity</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sections as $key => $item)
                            <tr>
                                <td>{{ $key + 1 }}</td>
                                <td><small class="text-muted fw-bold">{{ $item->section_code }}</small></td>
                                <td>
                                    <div class="fw-bold text-primary">{{ $item->name }}</div>
                                </td>
                                <td>{{ $item->capacity ?? 'N/A' }}</td>
                                <td>
                                    <button type="button"
                                        class="btn btn-sm toggle-status {{ $item->status == 1 ? 'btn-outline-success' : 'btn-outline-danger' }}"
                                        data-url="{{ route('sections.status', $item->id) }}">
                                        {{ $item->status == 1 ? 'Active' : 'Inactive' }}
                                    </button>
                                </td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-primary edit-btn"
                                            data-url="{{ route('sections.edit', $item->id) }}" title="Edit">
                                            <i class="bx bx-edit"></i>
                                        </button>
                                        @can('manage-academics')
                                        <a href="{{ route('sections.delete', $item->id) }}" class="btn btn-sm btn-outline-danger" id="delete">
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

@include('admin.sections.modals')

@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    // Script ke bilkul shuru mein ye add karein
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });

    $(document).ready(function() {
        if (!$.fn.DataTable.isDataTable('#example')) {
            $('#example').DataTable({
                order: [], // server order (newest first) rakho
                language: { emptyTable: 'No sections found.' }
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
        $('#addSectionModal, #editSectionModal').on('input change', '.is-invalid', function() {
            $(this).removeClass('is-invalid').nextAll('.invalid-feedback').first().remove();
        });
        $('#addSectionModal, #editSectionModal').on('hidden.bs.modal', function() {
            clearFieldErrors($(this).find('form'));
        });
        $('#addSectionModal').on('show.bs.modal', function() {
            $('#addSectionForm')[0].reset();
            $('#add_sec_code').val('');
        });

        // Section code preview (server wahi SEC-<pehla lafz> banata hai)
        function secCode(name) {
            let n = $.trim(name).toUpperCase();
            return n ? 'SEC-' + n.split(' ')[0] : '';
        }
        $('#add_sec_name').on('input', function() {
            $('#add_sec_code').val(secCode($(this).val())).removeClass('is-invalid').nextAll('.invalid-feedback').first().remove();
        });
        $('#edit_sec_name').on('input', function() {
            $('#edit_sec_code').val(secCode($(this).val())).removeClass('is-invalid').nextAll('.invalid-feedback').first().remove();
        });

        function submitSectionForm(form, modal) {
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

        $('#addSectionForm').on('submit', function(e) {
            e.preventDefault();
            submitSectionForm($(this), '#addSectionModal');
        });
        $('#editSectionForm').on('submit', function(e) {
            e.preventDefault();
            submitSectionForm($(this), '#editSectionModal');
        });

        // --- EDIT: load data into modal ---
        $(document).on('click', '.edit-btn', function() {
            $.ajax({
                url: $(this).data('url'),
                type: 'GET',
                dataType: 'json',
                success: function(data) {
                    $('#edit_sec_name').val(data.name);
                    $('#edit_sec_code').val(data.section_code);
                    $('#edit_sec_capacity').val(data.capacity);
                    $('#edit_sec_description').val(data.description);
                    $('#edit_sec_status').prop('checked', data.status == 1);
                    $('#editSectionForm').attr('action', "{{ url('sections/update') }}/" + data.id);
                    $('#editSectionModal').modal('show');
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
                type: 'POST',
                data: {
                    _token: '{{ csrf_token() }}' // Ye token security ke liye lazmi hai
                },
                success: function(res) {
                    let activeCount = parseInt($('#active-count').text());
                    let inactiveCount = parseInt($('#inactive-count').text());

                    if (res.status == 1) {
                        btn.removeClass('btn-danger').addClass('btn-success').text('Active');
                        $('#active-count').text(activeCount + 1);
                        $('#inactive-count').text(Math.max(0, inactiveCount - 1));
                        toastr.success(res.message);
                    } else {
                        btn.removeClass('btn-success').addClass('btn-danger').text('Inactive');
                        $('#active-count').text(Math.max(0, activeCount - 1));
                        $('#inactive-count').text(inactiveCount + 1);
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
                text: "Delete this section?",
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