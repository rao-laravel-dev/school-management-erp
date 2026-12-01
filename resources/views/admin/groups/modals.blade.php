{{-- ADD GROUP MODAL (Success Theme) --}}
<div class="modal fade" id="addGroupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="addGroupForm" action="{{ route('groups.store') }}" method="POST" autocomplete="off">
                @csrf
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="bx bx-plus-circle"></i> Add Group</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="add_group_name" class="form-label small fw-bold">Group Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="add_group_name" class="form-control form-control-sm" placeholder="e.g. Science, Arts">
                    </div>
                    <div class="mb-3">
                        <label for="add_group_code" class="form-label small fw-bold">Group Code <span class="text-danger">*</span></label>
                        <input type="text" name="group_code" id="add_group_code" class="form-control form-control-sm" placeholder="e.g. SCI, ART" maxlength="50" style="text-transform:uppercase">
                    </div>
                    <div class="mb-3">
                        <label for="add_group_description" class="form-label small fw-bold">Description (Optional)</label>
                        <textarea name="description" id="add_group_description" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <div class="mb-1">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="status" id="add_group_status" value="1" checked>
                            <label class="form-check-label small" for="add_group_status">Active Status</label>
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

{{-- EDIT GROUP MODAL (Warning Theme) --}}
<div class="modal fade" id="editGroupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="editGroupForm" method="POST" autocomplete="off">
                @csrf
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="bx bx-edit"></i> Edit Group</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_group_name" class="form-label small fw-bold">Group Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="edit_group_name" class="form-control form-control-sm">
                    </div>
                    <div class="mb-3">
                        <label for="edit_group_code" class="form-label small fw-bold">Group Code <span class="text-danger">*</span></label>
                        <input type="text" name="group_code" id="edit_group_code" class="form-control form-control-sm" maxlength="50" style="text-transform:uppercase">
                    </div>
                    <div class="mb-3">
                        <label for="edit_group_description" class="form-label small fw-bold">Description (Optional)</label>
                        <textarea name="description" id="edit_group_description" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <div class="mb-1">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="status" id="edit_group_status" value="1">
                            <label class="form-check-label small" for="edit_group_status">Active Status</label>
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
