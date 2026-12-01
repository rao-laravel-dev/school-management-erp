{{-- ADD SUBJECT MODAL (Success Theme) --}}
<div class="modal fade" id="addSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="addSubjectForm" action="{{ route('subjects.store') }}" method="POST" autocomplete="off">
                @csrf
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="bx bx-plus-circle"></i> Add Subject</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="add_sub_name" class="form-label small fw-bold">Subject Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="add_sub_name" class="form-control form-control-sm" placeholder="e.g. Mathematics, English">
                    </div>
                    <div class="mb-3">
                        <label for="add_sub_type" class="form-label small fw-bold">Subject Type <span class="text-danger">*</span></label>
                        <select name="type" id="add_sub_type" class="form-select form-select-sm">
                            <option value="">Choose type...</option>
                            <option value="Theory">Theory</option>
                            <option value="Practical">Practical</option>
                            <option value="Both">Both</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="add_sub_description" class="form-label small fw-bold">Description (Optional)</label>
                        <textarea name="description" id="add_sub_description" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <div class="mb-1">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="status" id="add_sub_status" value="1" checked>
                            <label class="form-check-label small" for="add_sub_status">Active Status</label>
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

{{-- EDIT SUBJECT MODAL (Warning Theme) --}}
<div class="modal fade" id="editSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="editSubjectForm" method="POST" autocomplete="off">
                @csrf
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="bx bx-edit"></i> Edit Subject</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_sub_name" class="form-label small fw-bold">Subject Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="edit_sub_name" class="form-control form-control-sm">
                    </div>
                    <div class="mb-3">
                        <label for="edit_sub_type" class="form-label small fw-bold">Subject Type <span class="text-danger">*</span></label>
                        <select name="type" id="edit_sub_type" class="form-select form-select-sm">
                            <option value="">Choose type...</option>
                            <option value="Theory">Theory</option>
                            <option value="Practical">Practical</option>
                            <option value="Both">Both</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="edit_sub_description" class="form-label small fw-bold">Description (Optional)</label>
                        <textarea name="description" id="edit_sub_description" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <div class="mb-1">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="status" id="edit_sub_status" value="1">
                            <label class="form-check-label small" for="edit_sub_status">Active Status</label>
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
