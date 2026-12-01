@extends($current_layout)

@section('content')

{{-- Breadcrumb --}}
<x-breadcrumb :items="[
    ['label' => 'Academic', 'url' => '#'],
    ['label' => 'Holidays', 'url' => route('event_type.index')],
]" />

<div class="card radius-10">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Holiday List</h5>
        <button type="button" class="btn btn-sm btn-success px-3" data-bs-toggle="modal" data-bs-target="#addHolidayModal" title="Add Holiday">
            <i class='bx bx-plus-circle'></i><span class="btn-text ms-1">Add Holiday</span>
        </button>
    </div>
    <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle" id="eventTypeTable">
                        <thead>
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>Name</th>
                                <th>Color</th>
                                <th>Off Day</th>
                                <th>Status</th>
                                <th style="width: 120px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($eventTypes as $row)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $row->name }}</td>
                                <td class="align-middle">
                                    {{-- Rounded Color Box with internal gap --}}
                                    <div class="d-inline-block align-middle"
                                        style="background: {{ $row->color }}; 
                width: 40px; 
                height: 30px; 
                border: 1px solid black; 
                border-radius: 8px; /* Bahar ki outline rounded */
                box-shadow: inset 0 0 0 4px white; /* Andar ki shadow bhi rounded hai */
                vertical-align: middle;">
                                    </div>

                                    {{-- Number (Color Code) --}}
                                    <span class="ms-2 align-middle">{{ $row->color }}</span>
                                </td>
                                <td>
                                    @if($row->is_off_day)
                                    <span class="badge rounded-pill bg-light-warning text-warning px-3">Off Day</span>
                                    @endif
                                </td>
                                <td>
                                    @if($row->status)
                                    <span class="badge rounded-pill bg-light-success text-success px-3">Active</span>
                                    @else
                                    <span class="badge rounded-pill bg-light-danger text-danger px-3">Inactive</span>
                                    @endif
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline-primary edit-btn"
                                        data-url="{{ route('event_type.edit', $row->id) }}" title="Edit">
                                        <i class="bx bx-edit"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger delete-btn" data-url="{{ route('event_type.delete', $row->id) }}" title="Delete">
                                        <i class="bx bx-trash"></i>
                                    </button>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
    </div>
</div>

@include('admin.event_type.modals')

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        $('#eventTypeTable').DataTable({
            order: [], // server order (newest first) rakho
            language: { emptyTable: 'No holidays found.' }
        });

        // AJAX error text: 419 session, 403 permission, warna server message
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

        // Red field input/select karte hi normal; modal band ho to sab saaf
        $('#addHolidayModal, #editHolidayModal').on('input change', '.is-invalid', function() {
            $(this).removeClass('is-invalid').nextAll('.invalid-feedback').first().remove();
        });
        $('#addHolidayModal, #editHolidayModal').on('hidden.bs.modal', function() {
            clearFieldErrors($(this).find('form'));
        });
        $('#addHolidayModal').on('show.bs.modal', function() {
            $('#addHolidayForm')[0].reset();
        });

        function submitHolidayForm(form, modal) {
            $.ajax({
                url: form.attr('action'),
                type: 'POST',
                data: form.serialize(),
                dataType: 'json',
                success: function(response) {
                    if (response.status) {
                        toastr.success(response.message);
                        $(modal).modal('hide');
                        setTimeout(() => location.reload(), 800);
                    }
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

        $('#addHolidayForm').on('submit', function(e) {
            e.preventDefault();
            submitHolidayForm($(this), '#addHolidayModal');
        });
        $('#editHolidayForm').on('submit', function(e) {
            e.preventDefault();
            submitHolidayForm($(this), '#editHolidayModal');
        });

        // --- EDIT: load data into modal ---
        $(document).on('click', '.edit-btn', function() {
            $.ajax({
                url: $(this).data('url'),
                type: 'GET',
                dataType: 'json',
                success: function(data) {
                    $('#edit_hol_name').val(data.name);
                    $('#edit_hol_color').val(data.color);
                    $('#edit_hol_off').prop('checked', data.is_off_day == 1);
                    $('#edit_hol_status').val(data.status ? 1 : 0);
                    $('#editHolidayForm').attr('action', "{{ url('event_type/update') }}/" + data.id);
                    $('#editHolidayModal').modal('show');
                },
                error: function(xhr) {
                    toastr.error(ajaxErrorMessage(xhr));
                }
            });
        });

            // Delete using SweetAlert and AJAX
            $(document).on('click', '.delete-btn', function(e) {
                e.preventDefault();
                let url = $(this).data('url'); // Button se URL get karein

                Swal.fire({
                    title: 'Are you sure?',
                    text: "You won't be able to revert this!",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#3085d6',
                    confirmButtonText: 'Yes, delete it!'
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            url: url,
                            type: 'GET', // Ab GET request bhejen
                            success: function(response) {
                                toastr.success(response.message);
                                setTimeout(() => location.reload(), 1000);
                            },
                            error: function(xhr) {
                                // Agar error ho toh message show karein
                                let errorMsg = xhr.responseJSON ? xhr.responseJSON.message : 'Error deleting record!';
                                toastr.error(errorMsg);
                            }
                        });
                    }
                });
            });
        });
    </script>
    @endpush
