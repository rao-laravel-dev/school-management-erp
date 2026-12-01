{{-- ADD CLASS-SUBJECT MODAL (Success Theme) --}}
<div class="modal fade" id="addClassSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form id="addClassSubjectForm" action="{{ route('school-class-subjects.save') }}" method="POST" autocomplete="off">
                @csrf
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="bx bx-plus-circle"></i> Assign Subjects</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="add_cs_class" class="form-label small fw-bold">Class(es) <span class="text-danger">*</span></label>
                            <select name="class_id[]" id="add_cs_class" class="form-select form-select-sm" multiple size="5">
                                @foreach($addClasses as $class)
                                <option value="{{ $class->id }}">{{ $class->name }}</option>
                                @endforeach
                            </select>
                            <small class="text-muted">Ctrl / Cmd + click for more than one.</small>
                        </div>
                        <div class="col-md-6">
                            <label for="add_cs_group" class="form-label small fw-bold">Group (Optional)</label>
                            <select name="group_id" id="add_cs_group" class="form-select form-select-sm">
                                <option value="">General / Compulsory</option>
                                @foreach($groups as $group)
                                <option value="{{ $group->id }}">{{ $group->name }} ({{ $group->group_code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label small fw-bold mb-0">Subjects <span class="text-danger">*</span></label>
                                <div class="form-check mb-0">
                                    <input type="checkbox" class="form-check-input" id="add_cs_all">
                                    <label class="form-check-label small" for="add_cs_all">Select all</label>
                                </div>
                            </div>
                            <div class="border rounded p-2" data-field="subject_ids">
                                <div class="row g-2">
                                    @foreach($subjects as $subject)
                                    <div class="col-6 col-md-4">
                                        <div class="form-check mb-0">
                                            <input type="checkbox" class="form-check-input add-cs-subject" name="subject_ids[]" value="{{ $subject->id }}" id="add_cs_sub_{{ $subject->id }}">
                                            <label class="form-check-label small" for="add_cs_sub_{{ $subject->id }}">{{ $subject->name }} <span class="badge bg-secondary">{{ $subject->type }}</span></label>
                                        </div>
                                    </div>
                                    @endforeach
                                </div>
                            </div>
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

{{-- EDIT CLASS-SUBJECT MODAL (Warning Theme) --}}
<div class="modal fade" id="editClassSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form id="editClassSubjectForm" method="POST" autocomplete="off">
                @csrf
                <input type="hidden" name="class_id" id="edit_cs_class_id">
                <input type="hidden" name="group_id" id="edit_cs_group_id">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="bx bx-edit"></i> Edit Assigned Subjects</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_cs_class_name" class="form-label small fw-bold">Class</label>
                        <input type="text" id="edit_cs_class_name" class="form-control form-control-sm bg-light" disabled>
                        {{-- Is group ki baqi classes par bhi update lagta hai --}}
                        <small class="text-muted d-none" id="edit_cs_affected"></small>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-bold mb-0">Subjects <span class="text-danger">*</span></label>
                        <div class="form-check mb-0">
                            <input type="checkbox" class="form-check-input" id="edit_cs_all">
                            <label class="form-check-label small" for="edit_cs_all">Select all</label>
                        </div>
                    </div>
                    <div class="border rounded p-2" data-field="subject_ids">
                        <div class="row g-2">
                            @foreach($subjects as $subject)
                            <div class="col-6 col-md-4">
                                <div class="form-check mb-1">
                                    <input type="checkbox" class="form-check-input edit-cs-subject" name="subject_ids[]" value="{{ $subject->id }}" id="edit_cs_sub_{{ $subject->id }}">
                                    <label class="form-check-label small" for="edit_cs_sub_{{ $subject->id }}">{{ $subject->name }} <span class="badge bg-secondary">{{ $subject->type }}</span></label>
                                </div>
                                {{-- Class-wise subject code: khali = purana ya auto (prefix + serial) --}}
                                <input type="text" class="form-control form-control-sm text-uppercase edit-cs-code"
                                    name="subject_codes[{{ $subject->id }}]" id="edit_cs_code_{{ $subject->id }}" maxlength="10" placeholder="Auto">
                            </div>
                            @endforeach
                        </div>
                    </div>
                    <div data-field="subject_codes"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm"><i class="bx bx-save"></i> Update</button>
                </div>
            </form>
        </div>
    </div>
</div>
