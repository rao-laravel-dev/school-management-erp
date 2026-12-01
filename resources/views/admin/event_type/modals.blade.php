{{-- ADD HOLIDAY MODAL (Success Theme) --}}
<div class="modal fade" id="addHolidayModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="addHolidayForm" action="{{ route('event_type.store') }}" method="POST" autocomplete="off">
                @csrf
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="bx bx-plus-circle"></i> Add Holiday</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="add_hol_name" class="form-label small fw-bold">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="add_hol_name" class="form-control form-control-sm" placeholder="e.g. Public Holiday, Exam">
                    </div>
                    <div class="mb-3">
                        <label for="add_hol_color" class="form-label small fw-bold">Color <span class="text-danger">*</span></label>
                        <input type="color" name="color" id="add_hol_color" class="form-control form-control-sm form-control-color" value="#0d6efd">
                    </div>
                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_off_day" id="add_hol_off" value="1">
                            <label class="form-check-label small" for="add_hol_off">Off Day (no classes - timetable shows Not Scheduled)</label>
                        </div>
                    </div>
                    <div class="mb-1">
                        <label for="add_hol_status" class="form-label small fw-bold">Status <span class="text-danger">*</span></label>
                        <select name="status" id="add_hol_status" class="form-select form-select-sm">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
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

{{-- EDIT HOLIDAY MODAL (Warning Theme) --}}
<div class="modal fade" id="editHolidayModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="editHolidayForm" method="POST" autocomplete="off">
                @csrf
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="bx bx-edit"></i> Edit Holiday</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_hol_name" class="form-label small fw-bold">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="edit_hol_name" class="form-control form-control-sm">
                    </div>
                    <div class="mb-3">
                        <label for="edit_hol_color" class="form-label small fw-bold">Color <span class="text-danger">*</span></label>
                        <input type="color" name="color" id="edit_hol_color" class="form-control form-control-sm form-control-color">
                    </div>
                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_off_day" id="edit_hol_off" value="1">
                            <label class="form-check-label small" for="edit_hol_off">Off Day (no classes - timetable shows Not Scheduled)</label>
                        </div>
                    </div>
                    <div class="mb-1">
                        <label for="edit_hol_status" class="form-label small fw-bold">Status <span class="text-danger">*</span></label>
                        <select name="status" id="edit_hol_status" class="form-select form-select-sm">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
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
