{{-- ADD CLASS MODAL (Success Theme) --}}
<div class="modal fade" id="addClassModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="addClassForm" action="{{ route('classes.store') }}" method="POST" autocomplete="off">
                @csrf
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="bx bx-plus-circle"></i> Add New Class</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="add_name" class="form-label small fw-bold">Class Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="add_name" class="form-control form-control-sm" placeholder="e.g. Grade 10">
                    </div>
                    <div class="row g-2 mb-1">
                        <div class="col-4">
                            <label for="add_numeric_name" class="form-label small fw-bold">Numeric <span class="text-danger">*</span></label>
                            <input type="number" name="numeric_name" id="add_numeric_name" class="form-control form-control-sm" placeholder="e.g. 10">
                        </div>
                        <div class="col-4">
                            <label for="add_class_code" class="form-label small fw-bold">Class Code <span class="text-danger">*</span></label>
                            <input type="text" name="class_code" id="add_class_code" class="form-control form-control-sm" placeholder="e.g. 10, KG1" maxlength="20" style="text-transform:uppercase">
                        </div>
                        <div class="col-4">
                            <label for="add_subject_prefix" class="form-label small fw-bold">Subject Prefix <span class="text-danger">*</span></label>
                            <input type="text" name="subject_prefix" id="add_subject_prefix" class="form-control form-control-sm" placeholder="e.g. 10, K1" maxlength="4" style="text-transform:uppercase">
                        </div>
                    </div>
                    <div class="mb-3">
                        <small class="text-muted">Code and prefix are filled from the numeric name; you can change them. <span id="add_roll_hint"></span></small>
                    </div>
                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="has_subjects" id="has_subjects" value="1" checked>
                            <label class="form-check-label small" for="has_subjects">This class has subject-wise teachers</label>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="add_class_description" class="form-label small fw-bold">Description (Optional)</label>
                        <textarea name="description" id="add_class_description" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <div class="mb-1">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="status" id="status" value="1" checked>
                            <label class="form-check-label small" for="status">Active Status</label>
                        </div>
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

{{-- EDIT CLASS MODAL (Warning Theme) --}}
<div class="modal fade" id="editClassModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="editClassForm" method="POST" autocomplete="off">
                @csrf
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="bx bx-edit"></i> Edit Class</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_name" class="form-label small fw-bold">Class Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="edit_name" class="form-control form-control-sm">
                    </div>
                    <div class="row g-2 mb-1">
                        <div class="col-4">
                            <label for="edit_numeric_name" class="form-label small fw-bold">Numeric <span class="text-danger">*</span></label>
                            <input type="number" name="numeric_name" id="edit_numeric_name" class="form-control form-control-sm">
                        </div>
                        <div class="col-4">
                            <label for="edit_class_code" class="form-label small fw-bold">Class Code <span class="text-danger">*</span></label>
                            <input type="text" name="class_code" id="edit_class_code" class="form-control form-control-sm" maxlength="20" style="text-transform:uppercase">
                        </div>
                        <div class="col-4">
                            <label for="edit_subject_prefix" class="form-label small fw-bold">Subject Prefix <span class="text-danger">*</span></label>
                            <input type="text" name="subject_prefix" id="edit_subject_prefix" class="form-control form-control-sm" maxlength="4" style="text-transform:uppercase">
                        </div>
                    </div>
                    <div class="mb-3">
                        <small class="text-muted">Existing subject codes are not renamed. <span id="edit_roll_hint"></span></small>
                    </div>
                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="has_subjects" id="edit_has_subjects" value="1">
                            <label class="form-check-label small" for="edit_has_subjects">This class has subject-wise teachers</label>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="edit_description" class="form-label small fw-bold">Description (Optional)</label>
                        <textarea name="description" id="edit_description" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <div class="mb-1">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="status" id="edit_status" value="1">
                            <label class="form-check-label small" for="edit_status">Active Status</label>
                        </div>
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
