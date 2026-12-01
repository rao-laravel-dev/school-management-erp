{{-- ADD SECTION MODAL (Success Theme) --}}
<div class="modal fade" id="addSectionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="addSectionForm" action="{{ route('sections.store') }}" method="POST" autocomplete="off">
                @csrf
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="bx bx-plus-circle"></i> Add Section</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="add_sec_name" class="form-label small fw-bold">Section Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="add_sec_name" class="form-control form-control-sm" placeholder="e.g. A, Blue or Morning">
                    </div>
                    <div class="mb-3">
                        <label for="add_sec_code" class="form-label small fw-bold">Section Code</label>
                        <input type="text" id="add_sec_code" class="form-control form-control-sm bg-light" placeholder="SEC-..." readonly>
                    </div>
                    <div class="mb-3">
                        <label for="add_sec_capacity" class="form-label small fw-bold">Capacity (Optional)</label>
                        <input type="number" name="capacity" id="add_sec_capacity" class="form-control form-control-sm" placeholder="e.g. 40">
                    </div>
                    <div class="mb-3">
                        <label for="add_sec_description" class="form-label small fw-bold">Description (Optional)</label>
                        <textarea name="description" id="add_sec_description" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <div class="mb-1">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="status" id="add_sec_status" value="1" checked>
                            <label class="form-check-label small" for="add_sec_status">Active Status</label>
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

{{-- EDIT SECTION MODAL (Warning Theme) --}}
<div class="modal fade" id="editSectionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="editSectionForm" method="POST" autocomplete="off">
                @csrf
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="bx bx-edit"></i> Edit Section</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_sec_name" class="form-label small fw-bold">Section Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="edit_sec_name" class="form-control form-control-sm">
                    </div>
                    <div class="mb-3">
                        <label for="edit_sec_code" class="form-label small fw-bold">Section Code</label>
                        <input type="text" id="edit_sec_code" class="form-control form-control-sm bg-light" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="edit_sec_capacity" class="form-label small fw-bold">Capacity (Optional)</label>
                        <input type="number" name="capacity" id="edit_sec_capacity" class="form-control form-control-sm">
                    </div>
                    <div class="mb-3">
                        <label for="edit_sec_description" class="form-label small fw-bold">Description (Optional)</label>
                        <textarea name="description" id="edit_sec_description" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <div class="mb-1">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="status" id="edit_sec_status" value="1">
                            <label class="form-check-label small" for="edit_sec_status">Active Status</label>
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
