@extends($current_layout)

@section('content')

{{-- Breadcrumb --}}
<x-breadcrumb :items="[
    ['label' => 'Academic', 'url' => '#'],
    ['label' => 'Groups', 'url' => route('groups.index')],
]" />

<div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 mb-3 align-items-center">
    <div class="col">
        <div class="card radius-10 border-start border-0 border-3 border-primary shadow-sm mb-0">
            <div class="card-body p-3">
                <div class="d-flex align-items-center">
                    <div>
                        <p class="mb-0 text-secondary small fw-normal">Total Groups</p>
                        <h4 class="my-0 text-primary fw-bold">{{ $groups->count() }}</h4>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-primary text-primary ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-group'></i>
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
                        <p class="mb-0 text-secondary small fw-normal">Active Groups</p>
                        <h4 class="my-0 text-success fw-bold" id="active-count">{{ $groups->where('status', 1)->count() }}</h4>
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
                        <p class="mb-0 text-secondary small fw-normal">Inactive Groups</p>
                        <h4 class="my-0 text-danger fw-bold" id="inactive-count">{{ $groups->where('status', 0)->count() }}</h4>
                    </div>
                    <div class="widgets-icons-2 rounded-circle bg-light-danger text-danger ms-auto" style="width: 45px; height: 45px; line-height: 45px;">
                        <i class='bx bxs-error-alt'></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col text-end ms-auto">
        <button type="button" class="btn btn-sm btn-success px-3" data-bs-toggle="modal" data-bs-target="#addGroupModal" title="Add Group">
            <i class='bx bx-plus-circle'></i><span class="btn-text ms-1">Add Group</span>
        </button>
    </div>
</div>

<div class="row">
    <div class="col-xl">
        <div class="card radius-10">
            <div class="card-header bg-transparent py-3">
                <h5 class="mb-0">Group List</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table id="example" class="table table-striped table-bordered align-middle" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th width="5%">#</th>
                                <th width="25%">Group Name</th>
                                <th width="20%">Group Code</th>
                                <th width="25%">Description</th>
                                <th width="10%">Status</th>
                                <th width="15%">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($groups as $key => $item)
                            <tr>
                                <td>{{ $key + 1 }}</td>
                                <td>
                                    <div class="fw-bold text-dark dark-readable text-capitalize">{{ $item->name }}</div>
                                </td>
                                
                                <td>
                                    <span class="badge bg-light-info text-info border border-info px-3 fw-bold">
                                        {{ $item->group_code }}
                                    </span>
                                </td>
                                
                                <td>{{ Str::limit($item->description, 50) ?? 'No description added.' }}</td>
                                <td>
                                    <button type="button"
                                        class="btn btn-sm toggle-status {{ $item->status == 1 ? 'btn-outline-success' : 'btn-outline-danger' }}"
                                        data-url="{{ route('groups.status', $item->id) }}">
                                        {{ $item->status == 1 ? 'Active' : 'Inactive' }}
                                    </button>
                                </td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-primary edit-btn"
                                            data-url="{{ route('groups.edit', $item->id) }}" title="Edit">
                                            <i class="bx bx-edit"></i>
                                        </button>
                                        @can('manage-academics')
                                        <a href="{{ route('groups.delete', $item->id) }}" class="btn btn-sm btn-outline-danger" id="delete" title="Delete">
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

@include('admin.groups.modals')

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        // 1. DataTable Initialization
        if (!$.fn.DataTable.isDataTable('#example')) {
            $('#example').DataTable({
                "pageLength": 10,
                "ordering": true,
                "order": [], // server order (newest first) rakho
                "language": {
                    "search": "Search Groups:",
                    "emptyTable": "No groups found."
                }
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
        $('#addGroupModal, #editGroupModal').on('input change', '.is-invalid', function() {
            $(this).removeClass('is-invalid').nextAll('.invalid-feedback').first().remove();
        });
        $('#addGroupModal, #editGroupModal').on('hidden.bs.modal', function() {
            clearFieldErrors($(this).find('form'));
        });
        $('#addGroupModal').on('show.bs.modal', function() {
            $('#addGroupForm')[0].reset();
            $('#add_group_code').removeData('touched');
        });

        // Group code: name se pehle 3 letters (uppercase), jab tak user code khud na badle
        $('#add_group_code, #edit_group_code').on('input', function() {
            $(this).data('touched', true);
        });
        $('#add_group_name').on('input', function() {
            let code = $('#add_group_code');
            if (!code.data('touched')) {
                code.val($(this).val().replace(/[^A-Za-z0-9]/g, '').substring(0, 3).toUpperCase());
                code.removeClass('is-invalid').nextAll('.invalid-feedback').first().remove(); // auto-fill ke baad red nahi rehna chahiye
            }
        });

        function submitGroupForm(form, modal) {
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

        $('#addGroupForm').on('submit', function(e) {
            e.preventDefault();
            submitGroupForm($(this), '#addGroupModal');
        });
        $('#editGroupForm').on('submit', function(e) {
            e.preventDefault();
            submitGroupForm($(this), '#editGroupModal');
        });

        // --- EDIT: load data into modal ---
        $(document).on('click', '.edit-btn', function() {
            $.ajax({
                url: $(this).data('url'),
                type: 'GET',
                dataType: 'json',
                success: function(data) {
                    $('#edit_group_name').val(data.name);
                    $('#edit_group_code').val(data.group_code);
                    $('#edit_group_description').val(data.description);
                    $('#edit_group_status').prop('checked', data.status == 1);
                    $('#editGroupForm').attr('action', "{{ url('groups/update') }}/" + data.id);
                    $('#editGroupModal').modal('show');
                },
                error: function(xhr) {
                    toastr.error(ajaxErrorMessage(xhr));
                }
            });
        });

        // 2. AJAX Status Toggle Logic for Global Groups
        $(document).on('click', '.toggle-status', function(e) {
            e.preventDefault();
            let btn = $(this);
            let url = btn.data('url');

            $.ajax({
                url: url,
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    let activeElem = $('#active-count');
                    let inactiveElem = $('#inactive-count');

                    let activeCount = parseInt(activeElem.text().trim()) || 0;
                    let inactiveCount = parseInt(inactiveElem.text().trim()) || 0;

                    if (response.status == 1) {
                        btn.removeClass('btn-danger').addClass('btn-success').text('Active');
                        activeElem.text(activeCount + 1);
                        inactiveElem.text(Math.max(0, inactiveCount - 1));
                        toastr.success(response.message);
                    } else {
                        btn.removeClass('btn-success').addClass('btn-danger').text('Inactive');
                        activeElem.text(Math.max(0, activeCount - 1));
                        inactiveElem.text(inactiveCount + 1);
                        toastr.error(response.message);
                    }
                },
                error: function(xhr) {
                    let errorMsg = xhr.responseJSON ? xhr.responseJSON.message : 'Server Error';
                    toastr.error('Error: ' + errorMsg);
                }
            });
        });

        // 3. SweetAlert2 for Group Delete Confirmation
        $(document).on('click', '#delete', function(e) {
            e.preventDefault();
            var link = $(this).attr("href");

            Swal.fire({
                title: 'Are you sure?',
                text: "Delete this group?",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Yes, delete it!',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = link;
                }
            });
        });
    });
</script>
@endpush