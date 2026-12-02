@extends($current_layout)
@section('content')

{{-- Breadcrumb --}}
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Fees Collection</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bx bx-home-alt"></i></a></li>
                <li class="breadcrumb-item active" aria-current="page">Fee Structure</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row">
    <!-- LEFT: Form -->
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0" id="formTitle">Add Fee Structure</h5>
            </div>
            <div class="card-body">
                <form id="feeStructureForm">
                    @csrf
                    <input type="hidden" id="feeStructureId" name="id">

                    <div class="mb-3">
                        <label class="form-label">Class</label>
                        <select class="form-select form-select-sm" id="school_class_id" name="school_class_id">
                            <option value="">Select</option>
                            @foreach($schoolClasses as $class)
                            <option value="{{ $class->id }}">{{ $class->name }}</option>
                            @endforeach
                        </select>
                        <div class="invalid-feedback" id="error-school_class_id"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Academic Year</label>
                        <select class="form-select form-select-sm" id="academic_year_id" name="academic_year_id">
                            <option value="">Select</option>
                            @foreach($academicYears as $year)
                            <option value="{{ $year->id }}">{{ $year->name }}</option>
                            @endforeach
                        </select>
                        <div class="invalid-feedback" id="error-academic_year_id"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Fee Type <span class="text-danger">*</span></label>
                        <select class="form-select form-select-sm" id="fee_type_id" name="fee_type_id">
                            <option value="">Select</option>
                            @foreach($feeTypes as $type)
                            <option value="{{ $type->id }}">{{ $type->name }}</option>
                            @endforeach
                        </select>
                        <div class="invalid-feedback" id="error-fee_type_id"></div>
                    </div>



                    <div class="mb-3">
                        <label class="form-label">Amount (Rs.) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" class="form-control form-control-sm" id="amount" name="amount">
                        <div class="invalid-feedback" id="error-amount"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Due Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control form-control-sm" id="due_date" name="due_date">
                        <div class="invalid-feedback" id="error-due_date"></div>
                    </div>

                    <button type="button" class="btn btn-secondary btn-sm" id="btnResetForm">Reset</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="btnSubmitFeeStructure">Save</button>
                </form>
            </div>
        </div>
    </div>

    <!-- RIGHT: Listing -->
    <div class="col-md-8">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Fee Structure List</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table id="viewDataTable" class="table table-striped table-bordered align-middle" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Class</th>
                                <th>Academic Year</th>
                                <th>Fee Type</th>
                                <th>Frequency</th> {{-- 🔥 Naya column --}}
                                <th>Amount</th>
                                <th>Due Date</th>
                                <th width="140">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($feeStructures as $fs)
                            <tr id="feeStructureRow{{ $fs->id }}">
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $fs->schoolClass->name ?? '-' }}</td>
                                <td>{{ $fs->academicYear->name ?? '-' }}</td>
                                <td>{{ $fs->feeType->name ?? '-' }}</td>
                                <td>
                                    @php
                                    $freqLabels = [
                                    'one_time' => ['label' => 'One-Time', 'badge' => 'bg-success'],
                                    'monthly' => ['label' => 'Monthly', 'badge' => 'bg-info'],
                                    'quarterly' => ['label' => 'Quarterly', 'badge' => 'bg-warning text-dark'],
                                    'half_yearly' => ['label' => 'Half-Yearly', 'badge' => 'bg-secondary'],
                                    'annual' => ['label' => 'Annual', 'badge' => 'bg-warning'],
                                    ];
                                    $freq = $freqLabels[$fs->feeType->frequency ?? ''] ?? ['label' => '-', 'badge' => 'bg-light text-dark'];
                                    @endphp
                                    <span class="badge {{ $freq['badge'] }}">{{ $freq['label'] }}</span>
                                </td>
                                <td>{{ number_format($fs->amount, 2) }}</td>
                                <td>{{ \Carbon\Carbon::parse($fs->due_date)->format('d-m-Y') }}</td>
                                <td>
                                    {{-- Generate button removed: fees come from Billing Settings (Generate Now / auto), Approve and Assign Fee --}}
                                    <button type="button" class="btn btn-outline-secondary btn-sm btnUngenerate"
                                        data-id="{{ $fs->id }}"
                                        data-label="{{ ($fs->schoolClass->name ?? '-') . ' / ' . ($fs->feeType->name ?? '-') . ' / ' . ($fs->academicYear->name ?? '-') }}"
                                        title="Ungenerate fee rows of a month">
                                        <i class="bx bx-eraser"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-warning btn-sm btnEditFeeStructure"
                                        data-id="{{ $fs->id }}"
                                        data-fee_type_id="{{ $fs->fee_type_id }}"
                                        data-school_class_id="{{ $fs->school_class_id }}"
                                        data-academic_year_id="{{ $fs->academic_year_id }}"
                                        data-amount="{{ $fs->amount }}"
                                        data-due_date="{{ $fs->due_date->format('Y-m-d') }}">
                                        <i class="bx bx-edit"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm delete-btn" data-id="{{ $fs->id }}">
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
    </div>
</div>

{{-- Ungenerate Modal: delete the payment-free fee rows of one structure + month --}}
<div class="modal fade" id="ungenerateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger">
                <h5 class="modal-title text-white">Ungenerate Fee Rows</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2"><strong id="ungenerateLabel"></strong></p>
                <label class="form-label" for="ungenerateMonth">Month <span class="text-danger">*</span></label>
                <input type="month" class="form-control form-control-sm" id="ungenerateMonth">
                <div class="small mt-2" id="ungeneratePreview"></div>
                <div class="small text-muted mt-2">Rows with a payment or late fee are never deleted. Unpaid vouchers of the affected students are refreshed or cancelled.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-danger btn-sm" id="btnUngenerateConfirm" disabled>Ungenerate</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $(function() {

        // ---------- DataTable ----------
        $('#viewDataTable').DataTable({
            "pageLength": 10,
            "ordering": true,
            "language": {
                "search": "Search:"
            }
        });

        const $form = $('#feeStructureForm');
        const $btnSubmit = $('#btnSubmitFeeStructure');
        const $formTitle = $('#formTitle');
        const $feeStructureId = $('#feeStructureId');

        // Field name -> readable label (labels mein "for" attribute nahi hai isliye manual map)
        const fieldLabels = {
            fee_type_id: 'Fee Type',
            school_class_id: 'Class',
            academic_year_id: 'Academic Year',
            amount: 'Amount',
            due_date: 'Due Date'
        };

        // ---------- Helper: clear validation errors ----------
        function clearErrors() {
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.invalid-feedback').text('');
        }

        // ---------- Helper: show validation errors ----------
        function showErrors(errors) {
            clearErrors();
            $.each(errors, function(field, messages) {
                $('#' + field).addClass('is-invalid');
                $('#error-' + field).text(messages[0]);
            });
        }

        // ---------- Reset form to "Add" mode ----------
        function resetForm() {
            $form[0].reset();
            $feeStructureId.val('');
            clearErrors();
            $formTitle.text('Add Fee Structure');
            $btnSubmit.text('Save');
        }

        $('#btnResetForm').on('click', function() {
            resetForm();
        });

        // ---------- Create / Update Submit ----------
        // store -> POST fee-structures/store  (route: fee_structures.store)
        // update -> POST fee-structures/update/{id} (route: fee_structures.update)
        $form.on('submit', function(e) {
            e.preventDefault();
            clearErrors();

            const id = $feeStructureId.val();
            // JS file ke script section mein:
            const url = id ?
                "{{ route('fee_structure.update', ':id') }}".replace(':id', id) :
                "{{ route('fee_structure.store') }}";

            const formData = {
                _token: "{{ csrf_token() }}",
                fee_type_id: $('#fee_type_id').val(),
                school_class_id: $('#school_class_id').val(),
                academic_year_id: $('#academic_year_id').val(),
                amount: $('#amount').val(),
                due_date: $('#due_date').val(),
            };

            // Update route bhi POST hai, method spoofing ki zaroorat nahi

            $btnSubmit.prop('disabled', true);

            $.ajax({
                url: url,
                type: 'POST',
                data: formData,
                success: function(res) {
                    toastr.success(res.message || 'Saved successfully.');
                    resetForm();

                    // Amount changed and unpaid rows exist: ask before changing them (partial / paid rows are never touched)
                    if (res.unpaid_rows > 0 && res.sync_url) {
                        Swal.fire({
                            title: 'Update ' + res.unpaid_rows + ' unpaid row(s) from ' + res.from_month + ' onward to Rs ' + res.amount + '?',
                            text: 'Older unpaid months keep their old amount. Rows with a payment, paid and N/A rows stay as they are.',
                            icon: 'question',
                            showCancelButton: true,
                            confirmButtonText: 'Yes, update',
                            cancelButtonText: 'No, keep old amount'
                        }).then(function(result) {
                            if (!result.isConfirmed) {
                                location.reload();
                                return;
                            }
                            $.post(res.sync_url, {
                                _token: "{{ csrf_token() }}"
                            }).done(function(r) {
                                toastr.success(r.message);
                            }).fail(function() {
                                toastr.error('Sync failed. Please try again.');
                            }).always(function() {
                                setTimeout(function() {
                                    location.reload();
                                }, 1500);
                            });
                        });
                        return;
                    }

                    setTimeout(function() {
                        location.reload();
                    }, 800);
                },
                error: function(xhr) {
                    if (xhr.status === 422) {
                        const errors = xhr.responseJSON.errors;
                        showErrors(errors);

                        // Sirf pehle field ka error toastr mein dikhao
                        const firstField = Object.keys(errors)[0];
                        const fieldLabel = fieldLabels[firstField] || firstField.replace(/_/g, ' ');
                        toastr.error(errors[firstField][0], fieldLabel);
                    } else {
                        toastr.error('Something went wrong. Please try again.');
                    }
                },
                complete: function() {
                    $btnSubmit.prop('disabled', false);
                }
            });
        });

        // ---------- Edit Button ----------
        $(document).on('click', '.btnEditFeeStructure', function() {
            const data = $(this).data();

            $feeStructureId.val(data.id);
            $('#fee_type_id').val(data.fee_type_id);
            $('#school_class_id').val(data.school_class_id);
            $('#academic_year_id').val(data.academic_year_id);
            $('#amount').val(data.amount);
            $('#due_date').val(data.due_date);

            clearErrors();
            $formTitle.text('Edit Fee Structure');
            $btnSubmit.text('Update');

            $('html, body').animate({
                scrollTop: 0
            }, 300);
        });

        // ---------- Delete Button (SweetAlert + Toastr) ----------
        // delete route GET hai: fee-structures/delete/{id} (route: fee_structures.delete)
        $(document).on('click', '.delete-btn', function() {
            const id = $(this).data('id');
            const $row = $('#feeStructureRow' + id);

            Swal.fire({
                title: 'Are you sure?',
                text: "This fee structure will be permanently deleted.",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, delete it!',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        // JS file ke script section mein:
                        url: "{{ route('fee_structure.delete', ':id') }}".replace(':id', id),
                        type: 'DELETE',
                        success: function(res) {
                            $row.fadeOut(300, function() {
                                $(this).remove();
                            });
                            toastr.success(res.message || 'Deleted successfully.');
                        },
                        error: function(xhr) {
                            // Server message (e.g. structure still has generated fee rows) pehle, warna generic
                            const msg = xhr.responseJSON && xhr.responseJSON.message ?
                                xhr.responseJSON.message :
                                'Failed to delete. Please try again.';
                            toastr.error(msg);
                        }
                    });
                }
            });
        });

        // ---------- Ungenerate (one structure + month) ----------
        // preview: GET fee-structure/ungenerate-preview/{id}?month=  |  delete: POST fee-structure/ungenerate/{id}
        const ungenerateModal = new bootstrap.Modal(document.getElementById('ungenerateModal'));
        const $ungenMonth = $('#ungenerateMonth');
        const $ungenPreview = $('#ungeneratePreview');
        const $ungenConfirm = $('#btnUngenerateConfirm');
        let ungenId = null;
        let ungenCounts = null;

        function ungenShowError(xhr, fallback) {
            const errors = xhr.responseJSON && xhr.responseJSON.errors;
            if (errors) {
                const first = Object.keys(errors)[0];
                toastr.error(errors[first][0]);
            } else {
                toastr.error(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : fallback);
            }
        }

        function loadUngenPreview() {
            ungenCounts = null;
            $ungenConfirm.prop('disabled', true);
            $ungenPreview.text('');
            if (!ungenId || !$ungenMonth.val()) {
                return;
            }
            $.get("{{ route('fee_structure.ungenerate_preview', ':id') }}".replace(':id', ungenId), {
                month: $ungenMonth.val()
            }, function(res) {
                ungenCounts = res;
                $ungenPreview.text(res.total + ' fee row(s) in this month: ' + res.deletable + ' can be deleted, ' + res.skipped + ' skipped (have payments).');
                $ungenConfirm.prop('disabled', res.deletable < 1);
            }).fail(function(xhr) {
                ungenShowError(xhr, 'Could not load the preview. Please try again.');
            });
        }

        $(document).on('click', '.btnUngenerate', function() {
            ungenId = $(this).data('id');
            $('#ungenerateLabel').text($(this).data('label'));
            $ungenMonth.val('{{ now()->format("Y-m") }}');
            ungenerateModal.show();
            loadUngenPreview();
        });

        $ungenMonth.on('change', loadUngenPreview);

        $ungenConfirm.on('click', function() {
            if (!ungenCounts) {
                return;
            }
            Swal.fire({
                title: 'Ungenerate fee rows?',
                text: ungenCounts.deletable + ' fee row(s) will be deleted, ' + ungenCounts.skipped + ' skipped (have payments).',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, delete them',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    $ungenConfirm.prop('disabled', true);
                    $.ajax({
                        url: "{{ route('fee_structure.ungenerate', ':id') }}".replace(':id', ungenId),
                        type: 'POST',
                        data: {
                            _token: "{{ csrf_token() }}",
                            month: $ungenMonth.val()
                        },
                        success: function(res) {
                            ungenerateModal.hide();
                            toastr.success(res.message);
                        },
                        error: function(xhr) {
                            ungenShowError(xhr, 'Failed to ungenerate. Please try again.');
                            loadUngenPreview();
                        }
                    });
                }
            });
        });

    });
</script>
@endpush