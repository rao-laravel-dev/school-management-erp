{{-- ADD EVENT MODAL (Success Theme) - index aur calendar page dono include karte hain --}}
<div class="modal fade" id="addEventModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form id="addEventForm" action="{{ route('academic_calendar.store') }}" method="POST" autocomplete="off" novalidate>
                @csrf
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="bx bx-plus-circle"></i> Add Event</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label for="add_ev_year" class="form-label small fw-bold">Academic Year <span class="text-danger">*</span></label>
                            <select name="academic_year_id" id="add_ev_year" class="form-select form-select-sm">
                                <option value="">Select Academic Year</option>
                                @foreach($academicYears as $year)
                                <option value="{{ $year->id }}">{{ $year->title ?? $year->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="add_ev_title" class="form-label small fw-bold">Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" id="add_ev_title" class="form-control form-control-sm" placeholder="e.g. Annual Sports Day">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Type <span class="text-danger">*</span></label>
                        <div class="d-flex flex-wrap gap-2" data-field="event_type_id">
                            @foreach($eventTypes as $type)
                            <div class="form-check form-check-inline border rounded px-2 py-1 m-0">
                                <input class="form-check-input" type="radio" name="event_type_id" id="add_ev_type_{{ $type->id }}" value="{{ $type->id }}">
                                <label class="form-check-label small" for="add_ev_type_{{ $type->id }}">{{ $type->name }}</label>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label for="add_ev_start" class="form-label small fw-bold">From Date <span class="text-danger">*</span></label>
                            <input type="date" name="start_date" id="add_ev_start" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label for="add_ev_end" class="form-label small fw-bold">To Date</label>
                            <input type="date" name="end_date" id="add_ev_end" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="mb-1">
                        <label for="add_ev_description" class="form-label small fw-bold">Description (Optional)</label>
                        <textarea name="description" id="add_ev_description" class="form-control form-control-sm" rows="2" placeholder="Short note"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm"><i class="bx bx-save"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- EDIT EVENT MODAL (Warning Theme) --}}
<div class="modal fade" id="editEventModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form id="editEventForm" method="POST" autocomplete="off" novalidate>
                @csrf
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="bx bx-edit"></i> Edit Event</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label for="edit_ev_year" class="form-label small fw-bold">Academic Year <span class="text-danger">*</span></label>
                            <select name="academic_year_id" id="edit_ev_year" class="form-select form-select-sm">
                                <option value="">Select Academic Year</option>
                                @foreach($academicYears as $year)
                                <option value="{{ $year->id }}">{{ $year->title ?? $year->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="edit_ev_title" class="form-label small fw-bold">Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" id="edit_ev_title" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Type <span class="text-danger">*</span></label>
                        <div class="d-flex flex-wrap gap-2" data-field="event_type_id">
                            @foreach($eventTypes as $type)
                            <div class="form-check form-check-inline border rounded px-2 py-1 m-0">
                                <input class="form-check-input" type="radio" name="event_type_id" id="edit_ev_type_{{ $type->id }}" value="{{ $type->id }}">
                                <label class="form-check-label small" for="edit_ev_type_{{ $type->id }}">{{ $type->name }}</label>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label for="edit_ev_start" class="form-label small fw-bold">From Date <span class="text-danger">*</span></label>
                            <input type="date" name="start_date" id="edit_ev_start" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label for="edit_ev_end" class="form-label small fw-bold">To Date</label>
                            <input type="date" name="end_date" id="edit_ev_end" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="mb-1">
                        <label for="edit_ev_description" class="form-label small fw-bold">Description (Optional)</label>
                        <textarea name="description" id="edit_ev_description" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm"><i class="bx bx-save"></i> Update</button>
                </div>
            </form>
        </div>
    </div>
</div>
