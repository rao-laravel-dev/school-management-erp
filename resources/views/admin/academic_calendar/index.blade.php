@extends($current_layout)

@section('content')

{{-- Breadcrumb --}}
<x-breadcrumb :items="[
    ['label' => 'Academic', 'url' => '#'],
    ['label' => 'Academic Calendar', 'url' => route('academic_calendar.index')],
]" />

<div class="card radius-10">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Academic Calendar List</h5>
        <div class="d-flex gap-2">
            <a href="{{ route('academic_calendar.calendar') }}" class="btn btn-outline-warning btn-sm">
                <i class="bx bx-calendar"></i> View Calendar
            </a>
            <button type="button" class="btn btn-sm btn-success px-3" data-bs-toggle="modal" data-bs-target="#addEventModal" title="Add Event">
                <i class='bx bx-plus-circle'></i><span class="btn-text ms-1">Add Event</span>
            </button>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered table-striped align-middle" id="calendarTable">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Title</th>
                        <th>Type</th>
                        <th>From Date</th>
                        <th>To Date</th>
                        <th>Description</th>
                        <th>Created By</th>
                        <th style="width: 120px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($events as $row)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>{{ $row->title }}</td>
                        <td>
                            <span class="badge rounded-pill px-3" style="background: {{ $row->eventType->color ?? '#ccc' }};">
                                {{ $row->eventType->name ?? '-' }}
                            </span>
                        </td>
                        <td>{{ $row->start_date->format('d M Y') }}</td>
                        <td>{{ $row->end_date?->format('d M Y') ?? '-' }}</td>
                        <td>{{ $row->description ?? '-' }}</td>
                        <td>{{ $row->creator->name ?? '-' }}</td>
                        <td>
                            <button type="button" class="btn btn-sm btn-outline-primary edit-btn"
                                data-url="{{ route('academic_calendar.edit', $row->id) }}" title="Edit">
                                <i class="bx bx-edit"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger delete-btn"
                                data-url="{{ route('academic_calendar.delete', $row->id) }}" title="Delete">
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


@include('admin.academic_calendar.modals')

@endsection

@push('scripts')
@include('admin.academic_calendar.modal_js')
<script>
$(document).ready(function() {
    $('#calendarTable').DataTable({
        order: [], // server order (newest first) rakho
        language: { emptyTable: 'No events found.' }
    });

    // --- EDIT: load data into modal ---
    $(document).on('click', '.edit-btn', function() {
        $.ajax({
            url: $(this).data('url'),
            type: 'GET',
            dataType: 'json',
            success: function(data) {
                fillEditEvent(data);
            },
            error: function(xhr) {
                toastr.error(evErrorMessage(xhr));
            }
        });
    });

    // Delete
    $(document).on('click', '.delete-btn', function(e) {
        e.preventDefault();
        let url = $(this).data('url');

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
                    type: 'GET',
                    success: function(response) {
                        toastr.success(response.message);
                        setTimeout(() => location.reload(), 1000);
                    },
                    error: function(xhr) {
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
