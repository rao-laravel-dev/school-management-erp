@extends($current_layout)
@section('content')

<x-breadcrumb :items="[
    ['label' => 'Student Information', 'url' => '#'],
    ['label' => 'Edit Student Profile', 'url' => route('students.edit', $student->id)],
]" />

<div class="row">
    <div class="col-xl-12 mx-auto">

        <div class="d-flex justify-content-end mb-3">
            <a href="{{ route('students.index') }}" class="btn btn-dark btn-sm"><i class="bx bx-list-ul me-1"></i>All Students</a>
        </div>

        <form id="studentAdmissionForm" action="{{ route('students.update', $student->id) }}" method="POST" enctype="multipart/form-data">
            @csrf

            <div class="accordion" id="admissionAccordion">

                {{-- 1. ACADEMIC & PERSONAL INFO --}}
                <div class="accordion-item">
                    <h2 class="accordion-header">
                        <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapseAcademic" aria-expanded="true" aria-controls="collapseAcademic">
                            <i class="bx bx-user-pin me-2"></i> Academic &amp; Personal Info
                        </button>
                    </h2>
                    <div id="collapseAcademic" class="accordion-collapse collapse show" data-bs-parent="#admissionAccordion">
                        <div class="accordion-body">
                            <div class="row g-3">

                                <div class="col-md-3">
                                    <label class="form-label" for="admission_no">Admission No <span class="text-danger">*</span></label>
                                    <input type="text" name="admission_no" id="admission_no" class="form-control form-control-sm bg-light fw-bold text-success" value="{{ old('admission_no', $student->admission_no) }}" readonly>
                                    @error('admission_no') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="roll_number">Roll No <span class="text-danger">*</span></label>
                                    <input type="text" name="roll_number" id="roll_number" class="form-control form-control-sm bg-light fw-bold text-success" value="{{ old('roll_number', $student->currentEnrollment->roll_no ?? '') }}" readonly>
                                    @error('roll_number') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="class_id">Class <span class="text-danger">*</span></label>
                                    <select name="class_id" id="class_id" class="form-select form-select-sm @error('class_id') is-invalid @enderror" autocomplete="off">
                                        <option value="">-- Select Class --</option>
                                        @foreach($classes as $class)
                                        <option value="{{ $class->id }}" {{ old('class_id', $student->currentEnrollment->class_id ?? '') == $class->id ? 'selected' : '' }}>
                                            {{ $class->name }}
                                        </option>
                                        @endforeach
                                    </select>
                                    @error('class_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="section_id">Section <span class="text-danger">*</span></label>
                                    <select name="section_id" id="section_id" class="form-select form-select-sm @error('section_id') is-invalid @enderror" autocomplete="off">
                                        <option value="">-- Select Section --</option>
                                        @foreach($sections as $section)
                                        <option value="{{ $section->id }}" data-group="{{ $section->group_id ?? '' }}" {{ old('section_id', $student->currentEnrollment->section_id ?? '') == $section->id ? 'selected' : '' }}>
                                            {{ $section->name }}
                                        </option>
                                        @endforeach
                                    </select>
                                    @error('section_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="first_name">First Name <span class="text-danger">*</span></label>
                                    <input type="text" name="first_name" id="first_name" class="form-control form-control-sm @error('first_name') is-invalid @enderror" value="{{ old('first_name', $student->first_name) }}" placeholder="Student First Name">
                                    @error('first_name') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="last_name">Last Name <span class="text-danger">*</span></label>
                                    <input type="text" name="last_name" id="last_name" class="form-control form-control-sm @error('last_name') is-invalid @enderror" value="{{ old('last_name', $student->last_name) }}" placeholder="Student Last Name">
                                    @error('last_name') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="date_of_birth">Date of Birth <span class="text-danger">*</span></label>
                                    <input type="date" name="date_of_birth" id="date_of_birth" class="form-control form-control-sm @error('date_of_birth') is-invalid @enderror" value="{{ old('date_of_birth', $student->date_of_birth) }}">
                                    @error('date_of_birth') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="gender">Gender <span class="text-danger">*</span></label>
                                    <select name="gender" id="gender" class="form-select form-select-sm @error('gender') is-invalid @enderror">
                                        <option value="">-- Select Gender --</option>
                                        <option value="male" {{ old('gender', $student->gender) == 'male' ? 'selected' : '' }}>Male</option>
                                        <option value="female" {{ old('gender', $student->gender) == 'female' ? 'selected' : '' }}>Female</option>
                                    </select>
                                    @error('gender') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="admission_date">Admission Date <span class="text-danger">*</span></label>
                                    <input type="date" name="admission_date" id="admission_date" class="form-control form-control-sm @error('admission_date') is-invalid @enderror" value="{{ old('admission_date', $student->admission_date) }}">
                                    @error('admission_date') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="category_id">Category</label>
                                    <select name="category_id" id="category_id" class="form-select form-select-sm @error('category_id') is-invalid @enderror">
                                        <option value="">-- Select Category --</option>
                                        @foreach($categories as $c)
                                        <option value="{{ $c->id }}" {{ old('category_id', $student->category_id) == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('category_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="religion">Religion</label>
                                    <input type="text" name="religion" id="religion" class="form-control form-control-sm @error('religion') is-invalid @enderror" value="{{ old('religion', $student->religion) }}" placeholder="e.g. Islam, Christian">
                                    @error('religion') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="caste">Caste</label>
                                    <input type="text" name="caste" id="caste" class="form-control form-control-sm @error('caste') is-invalid @enderror" value="{{ old('caste', $student->caste) }}" placeholder="e.g. Rajput">
                                    @error('caste') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="blood_group">Blood Group</label>
                                    <select name="blood_group" id="blood_group" class="form-select form-select-sm @error('blood_group') is-invalid @enderror">
                                        <option value="">-- Select Blood Group --</option>
                                        @foreach(['A+', 'A-', 'B+', 'B-', 'O+', 'O-', 'AB+', 'AB-'] as $bg)
                                        <option value="{{ $bg }}" {{ old('blood_group', $student->blood_group) == $bg ? 'selected' : '' }}>{{ $bg }}</option>
                                        @endforeach
                                    </select>
                                    @error('blood_group') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="house_id">House</label>
                                    <select name="house_id" id="house_id" class="form-select form-select-sm @error('house_id') is-invalid @enderror">
                                        <option value="">-- Select House --</option>
                                        @foreach($houses as $h)
                                        <option value="{{ $h->id }}" {{ old('house_id', $student->house_id) == $h->id ? 'selected' : '' }}>{{ $h->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('house_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="height">Height (ft)</label>
                                    <input type="text" name="height" id="height" class="form-control form-control-sm @error('height') is-invalid @enderror" value="{{ old('height', $student->height) }}" placeholder="e.g. 4.5 ft">
                                    @error('height') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="weight">Weight (kg)</label>
                                    <input type="text" name="weight" id="weight" class="form-control form-control-sm @error('weight') is-invalid @enderror" value="{{ old('weight', $student->weight) }}" placeholder="e.g. 35 kg">
                                    @error('weight') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="measurement_date">Measurement Date</label>
                                    <input type="date" name="measurement_date" id="measurement_date" class="form-control form-control-sm @error('measurement_date') is-invalid @enderror" value="{{ old('measurement_date', $student->measurement_date) }}">
                                    @error('measurement_date') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-3" id="groupWrapper" style="display:none;">
                                    <label class="form-label" for="group_id">Group / Stream <span id="groupAsterisk" class="text-danger d-none">*</span></label>
                                    <select name="group_id" id="group_id" class="form-select form-select-sm @error('group_id') is-invalid @enderror">
                                        <option value="">-- Select Group --</option>
                                        @foreach($groups as $group)
                                        <option value="{{ $group->id }}" {{ old('group_id', $student->currentEnrollment->group_id ?? '') == $group->id ? 'selected' : '' }}>{{ $group->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('group_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="student_photo">Student Photo</label>
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="flex-grow-1">
                                            <input type="file" name="student_photo" id="student_photo" class="form-control form-control-sm @error('student_photo') is-invalid @enderror" accept="image/*">
                                            @error('student_photo') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                            <small class="text-muted d-block mt-1">Max size 2MB (WebP preferred)</small>
                                        </div>
                                        <div class="border rounded d-flex align-items-center justify-content-center" style="width: 40px; height: 38px; min-width: 40px; overflow: hidden;">
                                            <img id="student_preview" src="{{ $student->photo_url }}" alt="Preview" style="width: 100%; height: 100%; object-fit: cover;">
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-12">
                                    <label class="form-label" for="medical_history">Medical History / Internal Remarks</label>
                                    <textarea name="medical_history" id="medical_history" class="form-control form-control-sm @error('medical_history') is-invalid @enderror" rows="3" placeholder="Write any medical concerns or academic internal notes here...">{{ old('medical_history', $student->medical_history) }}</textarea>
                                    @error('medical_history') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                            </div>
                        </div>
                    </div>
                </div>

                {{-- 2. PARENT / GUARDIAN DETAILS --}}
                <div class="accordion-item">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseParent" aria-expanded="false" aria-controls="collapseParent">
                            <i class="bx bx-group me-2"></i> Parent / Guardian Details
                        </button>
                    </h2>
                    <div id="collapseParent" class="accordion-collapse collapse" data-bs-parent="#admissionAccordion">
                        <div class="accordion-body">
                            <div class="row g-3">
                                {{-- Sibling banner (JS) isi ke baad lagta hai --}}
                                <div class="col-12 parent-details-heading p-0"></div>
                                <div class="col-md-4">
                                    <label class="form-label" for="father_name">Father Name <span class="text-danger">*</span></label>
                                    <input type="text" name="father_name" id="father_name" class="form-control form-control-sm @error('father_name') is-invalid @enderror" value="{{ old('father_name', $student->parent->father_name ?? '') }}" placeholder="Father Name">
                                    @error('father_name') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="father_phone">Father Phone <span class="text-danger">*</span></label>
                                    <input type="text" autocomplete="off" name="father_phone" id="father_phone" class="form-control form-control-sm @error('father_phone') is-invalid @enderror" value="{{ old('father_phone', $student->parent->father_phone ?? '') }}" placeholder="Father Phone">
                                    @error('father_phone') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="father_photo">Father Photo</label>
                                    <div class="d-flex gap-2">
                                        <input type="file" name="father_photo" id="father_photo" class="form-control form-control-sm @error('father_photo') is-invalid @enderror" accept="image/*">
                                        <img id="father_preview" src="{{ $student->parent ? $student->parent->father_photo_url : asset('uploads/no_image.jpg') }}" style="width:38px; height:38px; object-fit:cover" class="border rounded">
                                    </div>
                                    @error('father_photo') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label" for="mother_name">Mother Name</label>
                                    <input type="text" name="mother_name" id="mother_name" class="form-control form-control-sm @error('mother_name') is-invalid @enderror" value="{{ old('mother_name', $student->parent->mother_name ?? '') }}" placeholder="Mother Name">
                                    @error('mother_name') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="mother_phone">Mother Phone</label>
                                    <input type="text" autocomplete="off" name="mother_phone" id="mother_phone" class="form-control form-control-sm @error('mother_phone') is-invalid @enderror" value="{{ old('mother_phone', $student->parent->mother_phone ?? '') }}" placeholder="Mother Phone">
                                    @error('mother_phone') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="mother_photo">Mother Photo</label>
                                    <div class="d-flex gap-2">
                                        <input type="file" name="mother_photo" id="mother_photo" class="form-control form-control-sm @error('mother_photo') is-invalid @enderror" accept="image/*">
                                        <img id="mother_preview" src="{{ $student->parent ? $student->parent->mother_photo_url : asset('uploads/no_image.jpg') }}" style="width:38px; height:38px; object-fit:cover" class="border rounded">
                                    </div>
                                    @error('mother_photo') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12 my-2 py-2 bg-light rounded px-3">
                                    <span class="fw-bold text-secondary me-3 small">If Guardian is :</span>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input g-check" type="radio" name="is_guardian" id="g_father" value="father" {{ old('is_guardian', $student->parent->is_guardian ?? 'father') == 'father' ? 'checked' : '' }}>
                                        <label class="form-check-label" for="g_father">Father</label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input g-check" type="radio" name="is_guardian" id="g_mother" value="mother" {{ old('is_guardian', $student->parent->is_guardian ?? '') == 'mother' ? 'checked' : '' }}>
                                        <label class="form-check-label" for="g_mother">Mother</label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input g-check" type="radio" name="is_guardian" id="g_other" value="other" {{ old('is_guardian', $student->parent->is_guardian ?? '') == 'other' ? 'checked' : '' }}>
                                        <label class="form-check-label" for="g_other">Other</label>
                                    </div>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label" for="guardian_name">Guardian Name <span class="text-danger">*</span></label>
                                    <input type="text" name="guardian_name" id="guardian_name" class="form-control form-control-sm @error('guardian_name') is-invalid @enderror" value="{{ old('guardian_name', $student->parent->guardian_name ?? '') }}" readonly>
                                    @error('guardian_name') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="guardian_relation">Guardian Relation <span class="text-danger">*</span></label>
                                    <input type="text" name="guardian_relation" id="guardian_relation" class="form-control form-control-sm @error('guardian_relation') is-invalid @enderror" value="{{ old('guardian_relation', $student->parent->guardian_relation ?? 'Father') }}" readonly>
                                    @error('guardian_relation') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="guardian_email">Guardian Email</label>
                                    <input type="email" name="guardian_email" id="guardian_email" class="form-control form-control-sm @error('guardian_email') is-invalid @enderror" value="{{ old('guardian_email', $student->parent->guardian_email ?? '') }}" placeholder="guardian@example.com">
                                    @error('guardian_email') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label" for="guardian_phone">Guardian Phone <span class="text-danger">*</span></label>
                                    <input type="text" autocomplete="off" name="guardian_phone" id="guardian_phone" class="form-control form-control-sm @error('guardian_phone') is-invalid @enderror" value="{{ old('guardian_phone', $student->parent->guardian_phone ?? '') }}" readonly>
                                    @error('guardian_phone') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="guardian_address">Guardian Address</label>
                                    <input type="text" name="guardian_address" id="guardian_address" class="form-control form-control-sm @error('guardian_address') is-invalid @enderror" value="{{ old('guardian_address', $student->parent->guardian_address ?? '') }}" placeholder="Complete Residential Address">
                                    @error('guardian_address') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="guardian_photo">Guardian Photo</label>
                                    <div class="d-flex gap-2">
                                        <input type="file" name="guardian_photo" id="guardian_photo" class="form-control form-control-sm @error('guardian_photo') is-invalid @enderror" accept="image/*" disabled>
                                        <img id="guardian_preview" src="{{ $student->parent ? $student->parent->guardian_photo_url : asset('uploads/no_image.jpg') }}" style="width:38px; height:38px; object-fit:cover" class="border rounded">
                                    </div>
                                    @error('guardian_photo') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                {{-- Guardian Login Password (optional: blank = purana password rahega) --}}
                                <div class="col-md-6">
                                    <label class="form-label" for="guardian_password">New Guardian System Password</label>
                                    <div class="input-group">
                                        <input type="password" autocomplete="new-password" name="guardian_password" id="guardian_password" class="form-control form-control-sm @error('guardian_password') is-invalid @enderror" placeholder="••••••••">
                                        <button class="btn btn-outline-secondary toggle-password" type="button" data-target="guardian_password">
                                            <i class="bx bx-hide" id="guardian_password_icon"></i>
                                        </button>
                                    </div>
                                    @error('guardian_password') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    <small class="text-muted">Leave blank to keep current password.</small>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="guardian_password_confirmation">Confirm New Guardian Password</label>
                                    <div class="input-group">
                                        <input type="password" autocomplete="new-password" name="guardian_password_confirmation" id="guardian_password_confirmation" class="form-control form-control-sm @error('guardian_password_confirmation') is-invalid @enderror" placeholder="••••••••">
                                        <button class="btn btn-outline-secondary toggle-password" type="button" data-target="guardian_password_confirmation">
                                            <i class="bx bx-hide" id="guardian_password_confirmation_icon"></i>
                                        </button>
                                    </div>
                                    @error('guardian_password_confirmation') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 3. IDENTIFICATION DOCUMENTS --}}
                <div class="accordion-item">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseDocs" aria-expanded="false" aria-controls="collapseDocs">
                            <i class="bx bx-id-card me-2"></i> Identification Documents
                        </button>
                    </h2>
                    <div id="collapseDocs" class="accordion-collapse collapse" data-bs-parent="#admissionAccordion">
                        <div class="accordion-body">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label" for="father_cnic">Father CNIC No.</label>
                                    <input type="text" autocomplete="off" name="father_cnic" id="father_cnic" class="form-control form-control-sm @error('father_cnic') is-invalid @enderror" value="{{ old('father_cnic', $student->parent->father_cnic ?? '') }}" placeholder="eg: 42101-1234567-8">
                                    @error('father_cnic') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="father_cnic_front">Father CNIC Front</label>
                                    <div class="d-flex gap-2">
                                        <input type="file" name="father_cnic_front" id="father_cnic_front" class="form-control form-control-sm @error('father_cnic_front') is-invalid @enderror" accept="image/*">
                                        <img id="father_cnic_front_preview" src="{{ !empty($student->parent->father_cnic_front) ? asset('uploads/documents/'.$student->parent->father_cnic_front) : asset('uploads/no_image.jpg') }}" style="width:38px; height:38px; object-fit:cover" class="border rounded">
                                    </div>
                                    @error('father_cnic_front') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="father_cnic_back">Father CNIC Back</label>
                                    <div class="d-flex gap-2">
                                        <input type="file" name="father_cnic_back" id="father_cnic_back" class="form-control form-control-sm @error('father_cnic_back') is-invalid @enderror" accept="image/*">
                                        <img id="father_cnic_back_preview" src="{{ !empty($student->parent->father_cnic_back) ? asset('uploads/documents/'.$student->parent->father_cnic_back) : asset('uploads/no_image.jpg') }}" style="width:38px; height:38px; object-fit:cover" class="border rounded">
                                    </div>
                                    @error('father_cnic_back') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label" for="mother_cnic">Mother CNIC No.</label>
                                    <input type="text" autocomplete="off" name="mother_cnic" id="mother_cnic" class="form-control form-control-sm @error('mother_cnic') is-invalid @enderror" value="{{ old('mother_cnic', $student->parent->mother_cnic ?? '') }}" placeholder="eg: 42101-1234567-9">
                                    @error('mother_cnic') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="mother_cnic_front">Mother CNIC Front</label>
                                    <div class="d-flex gap-2">
                                        <input type="file" name="mother_cnic_front" id="mother_cnic_front" class="form-control form-control-sm @error('mother_cnic_front') is-invalid @enderror" accept="image/*">
                                        <img id="mother_cnic_front_preview" src="{{ !empty($student->parent->mother_cnic_front) ? asset('uploads/documents/'.$student->parent->mother_cnic_front) : asset('uploads/no_image.jpg') }}" style="width:38px; height:38px; object-fit:cover" class="border rounded">
                                    </div>
                                    @error('mother_cnic_front') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="mother_cnic_back">Mother CNIC Back</label>
                                    <div class="d-flex gap-2">
                                        <input type="file" name="mother_cnic_back" id="mother_cnic_back" class="form-control form-control-sm @error('mother_cnic_back') is-invalid @enderror" accept="image/*">
                                        <img id="mother_cnic_back_preview" src="{{ !empty($student->parent->mother_cnic_back) ? asset('uploads/documents/'.$student->parent->mother_cnic_back) : asset('uploads/no_image.jpg') }}" style="width:38px; height:38px; object-fit:cover" class="border rounded">
                                    </div>
                                    @error('mother_cnic_back') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 4. LOGIN SECURITY SETUP (blank = current password rakho) --}}
                <div class="accordion-item">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseSecurity" aria-expanded="false" aria-controls="collapseSecurity">
                            <i class="bx bx-shield-quarter me-2"></i> Login Security Setup (Leave blank to keep current)
                        </button>
                    </h2>
                    <div id="collapseSecurity" class="accordion-collapse collapse" data-bs-parent="#admissionAccordion">
                        <div class="accordion-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="password">New Student System Password</label>
                                    <div class="input-group">
                                        <input type="password" autocomplete="new-password" name="password" id="password" class="form-control form-control-sm @error('password') is-invalid @enderror" placeholder="••••••••">
                                        <button class="btn btn-outline-secondary toggle-password" type="button" data-target="password">
                                            <i class="bx bx-hide" id="password_icon"></i>
                                        </button>
                                    </div>
                                    @error('password') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="password_confirmation">Confirm New Password</label>
                                    <div class="input-group">
                                        <input type="password" autocomplete="new-password" name="password_confirmation" id="password_confirmation" class="form-control form-control-sm @error('password_confirmation') is-invalid @enderror" placeholder="••••••••">
                                        <button class="btn btn-outline-secondary toggle-password" type="button" data-target="password_confirmation">
                                            <i class="bx bx-hide" id="password_confirmation_icon"></i>
                                        </button>
                                    </div>
                                    @error('password_confirmation') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div> {{-- /accordion --}}

            {{-- FEE CONCESSION / DISCOUNT (add / remove via AJAX with manage-discount-policies; own ids so the legacy create-page JS above can never touch it) --}}
            <div class="card mt-3" id="edit_fee_concession_card">
                <div class="card-header">
                    <i class="bx bx-discount me-2"></i> Fee Concession / Discount
                    @cannot('manage-discount-policies')
                    <span class="badge bg-secondary-subtle text-secondary ms-1">Read only</span>
                    @endcannot
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Policy</th>
                                    <th>Type</th>
                                    <th>Fee Type</th>
                                    <th class="text-end">Value</th>
                                    <th>Remarks</th>
                                    <th>Status</th>
                                    @can('manage-discount-policies')
                                    <th class="text-center">Action</th>
                                    @endcan
                                </tr>
                            </thead>
                            <tbody id="editDiscountRows">
                                <tr id="editDiscountEmptyRow" class="{{ $discounts->isEmpty() ? '' : 'd-none' }}">
                                    <td colspan="7" class="text-muted">No discount applied.</td>
                                </tr>
                                @foreach($discounts as $discount)
                                @php
                                    $policy = $discount->discountPolicy;
                                    $isScholarshipRow = $policy && $scholarshipCategoryId && $policy->policy_type === 'category' && (int) $policy->category_id === (int) $scholarshipCategoryId;
                                @endphp
                                <tr class="edit-discount-row" data-id="{{ $discount->id }}" data-sibling="{{ optional($policy)->policy_type === 'sibling' ? 1 : 0 }}" data-scholarship="{{ $isScholarshipRow ? 1 : 0 }}">
                                    <td>{{ optional($policy)->name ?: '-' }}</td>
                                    <td><span class="badge bg-secondary-subtle text-secondary text-uppercase">{{ optional($policy)->policy_type ?: '-' }}</span></td>
                                    <td>{{ optional(optional($policy)->feeType)->name ?: 'All Fees' }}</td>
                                    <td class="text-end">
                                        @if($policy)
                                            {{ $policy->discount_type === 'percentage' ? rtrim(rtrim(number_format($policy->discount_value, 2), '0'), '.') . '%' : 'Rs ' . number_format($discount->amount ?: $policy->discount_value) }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>{{ $discount->remarks ?: '-' }}</td>
                                    <td><span class="badge {{ $discount->status ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">{{ $discount->status ? 'Active' : 'Inactive' }}</span></td>
                                    @can('manage-discount-policies')
                                    <td class="text-center">
                                        <button type="button" class="btn btn-danger btn-sm edit-discount-remove" data-id="{{ $discount->id }}">Remove</button>
                                    </td>
                                    @endcan
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @can('manage-discount-policies')
                    {{-- Add discount: inputs bina name ke (main update form ke saath submit nahi hote) --}}
                    <div class="row g-2 mt-2 align-items-end" id="editDiscountAddRow">
                        <div class="col-12 col-md-4">
                            <label class="form-label small" for="editDiscountPolicy">Add Discount</label>
                            <select id="editDiscountPolicy" class="form-select form-select-sm">
                                <option value="">Select policy</option>
                                @foreach($discountPolicies as $dp)
                                <option value="{{ $dp->id }}"
                                    data-policy-type="{{ $dp->policy_type }}"
                                    data-category-id="{{ $dp->category_id }}"
                                    data-discount-type="{{ $dp->discount_type }}">
                                    {{ $dp->name }} ({{ optional($dp->feeType)->name ?: 'All Fees' }}, {{ $dp->discount_type === 'percentage' ? rtrim(rtrim(number_format($dp->discount_value, 2), '0'), '.') . '%' : 'Rs ' . number_format($dp->discount_value) }})
                                </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-2 d-none" id="editDiscountAmountWrap">
                            <label class="form-label small" for="editDiscountAmount">Amount (Rs.) <span class="text-danger d-none" id="editDiscountAmountReq">*</span></label>
                            <input type="number" min="0.01" step="0.01" id="editDiscountAmount" class="form-control form-control-sm" placeholder="Policy value">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label small" for="editDiscountRemarks">Remarks (optional)</label>
                            <input type="text" id="editDiscountRemarks" maxlength="500" class="form-control form-control-sm">
                        </div>
                        <div class="col-12 col-md-2">
                            <button type="button" class="btn btn-primary btn-sm w-100" id="editDiscountAddBtn"><i class="bx bx-plus"></i> Add</button>
                        </div>
                    </div>
                    @endcan
                </div>
            </div>

            {{-- FEE STRUCTURE ALLOCATION (read-only on edit) --}}
            <div class="card mt-3" id="edit_fee_allocation_card">
                <div class="card-header">
                    <i class="bx bx-money me-2"></i> Fee Structure Allocation <span class="badge bg-secondary-subtle text-secondary ms-1">Read only</span>
                </div>
                <div class="card-body">
                    @if($studentFees->isEmpty())
                        <p class="text-muted mb-0">No fees allocated.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Fee Head</th>
                                        <th class="text-end">Amount</th>
                                        <th class="text-end">Discount</th>
                                        <th class="text-end">Payable</th>
                                        <th class="text-end">Paid</th>
                                        <th>Due Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($studentFees as $fee)
                                    @php
                                        $feeBadge = match ($fee->status) {
                                            'paid' => 'bg-success-subtle text-success',
                                            'partial' => 'bg-warning-subtle text-warning',
                                            'excluded' => 'bg-secondary-subtle text-secondary',
                                            default => 'bg-danger-subtle text-danger',
                                        };
                                    @endphp
                                    <tr>
                                        <td>{{ optional($fee->feeType)->name ?: '-' }}</td>
                                        <td class="text-end">{{ number_format($fee->amount, 2) }}</td>
                                        <td class="text-end">{{ number_format($fee->discount, 2) }}@if($fee->concession_total > 0)<small class="d-block text-success">Conc. -{{ number_format($fee->concession_total, 2) }}</small>@endif</td>
                                        <td class="text-end">{{ number_format(max(0, $fee->amount - $fee->discount), 2) }}</td>
                                        {{-- old: $fee->paid_amount (= cash + concession); Paid shows cash --}}
                                        <td class="text-end">{{ number_format($fee->cash_paid, 2) }}</td>
                                        <td>{{ $fee->due_date ? \Carbon\Carbon::parse($fee->due_date)->format('d M Y') : '-' }}</td>
                                        <td><span class="badge {{ $feeBadge }} text-capitalize">{{ $fee->status }}</span></td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    <p class="small text-muted mt-2 mb-0">Discounts and fees are not editable here.</p>
                </div>
            </div>

            <div class="mt-3 text-end">
                <button type="submit" class="btn btn-success btn-sm px-4">
                    <i class="bx bx-save me-1"></i> Update Student Profile
                </button>
            </div>
        </form>

    </div>
</div>

@endsection
@push('scripts')
<script>
    $(document).ready(function() {

        // --- TOASTR GLOBAL CONFIGURATION ---
        toastr.options = {
            "closeButton": true,
            "progressBar": true,
            "positionClass": "toast-top-right",
            "timeOut": "6000",
            "showDuration": "300",
            "hideDuration": "1000"
        };

        // --- DIRECT SESSION CHECK ---
        @if(Session::has('toastr-success') || session('toastr-success'))
            toastr.success("{!! session('toastr-success') !!}", "Success");
        @endif

        @if(Session::has('toastr-error') || session('toastr-error'))
            toastr.error("{!! session('toastr-error') !!}", "Execution Failure");
        @endif

        // --- 1. LIVE ACADEMIC IDENTIFIERS ENGINE ---
        // DB wali original values — admission_no edit par kabhi change nahi hota, roll_no sirf placement change par naya banta hai
        const origAdmissionNo = @json($student->admission_no);
        const origRollNo = @json($student->currentEnrollment->roll_no ?? '');
        const origClass = @json((string) ($student->currentEnrollment->class_id ?? ''));
        const origSection = @json((string) ($student->currentEnrollment->section_id ?? ''));
        const origGroup = @json((string) ($student->currentEnrollment->group_id ?? ''));

        function triggerIdentifierEngine() {
            let classId = $("select[name='class_id']").val();
            let sectionId = $("select[name='section_id']").val();
            let groupId = $("select[name='group_id']").val();

            // Placement original jaisi hai to originals wapas, AJAX nahi
            // T372: roll sirf class/section badalne par naya banta hai, group akela badle to roll wahi (isliye group yahan compare nahi)
            if ((classId || '') === origClass && (sectionId || '') === origSection) {
                $("#admission_no").val(origAdmissionNo);
                $("#roll_number").val(origRollNo);
                if (classId && sectionId) {
                    showTemporaryFeeStructure();
                }
                return;
            }

            if (classId) {
                $.ajax({
                    url: "{{ route('students.get_identifiers') }}",
                    type: "GET",
                    data: {
                        class_id: classId,
                        section_id: sectionId,
                        group_id: groupId,
                        student_id: "{{ $student->id ?? '' }}"
                    },
                    success: function(res) {
                        if (res.success) {
                            // admission_no edit par nahi badalta (sirf roll_no preview)
                            $("#roll_number").val(res.roll_no);
                        } else {
                            // T358 R0: clear roll error (e.g. "Section full (99 students), create another section.")
                            $("#roll_number").val('');
                            toastr.error(res.message || 'Roll no could not be generated.');
                        }
                    },
                    error: function() {
                        console.error("SmartSchool Live Identifier Pipeline Latency detected.");
                    }
                });

                if (classId && sectionId) {
                    showTemporaryFeeStructure();
                } else {
                    hideFeeCard();
                }
            } else {
                hideFeeCard();
            }
        }

        // --- 2. DYNAMIC CLASS AND SECTIONS PIPELINE ---
        $('#class_id').on('change', function() {
            var classId = $(this).val();
            var sectionDropdown = $('#section_id');
            
            sectionDropdown.empty().append('<option value="">-- Select Section --</option>');
            
            // Only overwrite inputs on MANUAL change action
            $('#roll_number').val('Generating...').attr('placeholder', 'Automatic Allocation...'); 
            hideFeeCard();

            // T372: class badalne par Group dropdown us class ke groups ke hisaab se (purana saved group clear)
            applyGroupField(classId, true);
            $('#group_id').prop('disabled', false); // T372: naya class = section list khali, lock hat jaye (section chunne par dobara lagega)

            if (!classId) {
                $('#roll_number').val('');
                return;
            }

            triggerIdentifierEngine();

            $.ajax({
                url: "/students/get-sections/" + classId,
                type: "GET",
                dataType: "json",
                success: function(response) {
                    if (response.status === 'success' && response.data.length > 0) {
                        $.each(response.data, function(key, value) {
                            // [.toUpperCase() Applied here for section names display fix]
                            sectionDropdown.append('<option value="' + value.id + '" data-group="' + (value.group_id || '') + '">' + value.name.toUpperCase() + '</option>');
                        });
                    } else {
                        toastr.warning("No active sections configuration detected for this class.", "Data Check");
                    }
                },
                error: function(xhr, status, error) {
                    toastr.error("Critical architecture breakdown loading sections.", "Pipeline Error");
                }
            });
        });

        // T372: class_id => [group ids]; Group dropdown sirf grouped class par, sirf us class ke groups ke saath
        const classGroups = @json($classGroups);
        function applyGroupField(classId, clearValue) {
            let ids = (classId && classGroups[classId]) ? classGroups[classId] : [];
            if (ids.length === 0) {
                $('#groupWrapper').hide();
                $('#group_id').val('');
                $('#groupAsterisk').addClass('d-none');
                return;
            }
            $('#group_id option').each(function() {
                let gid = $(this).val();
                if (gid === '') return;
                let allowed = ids.indexOf(parseInt(gid, 10)) !== -1;
                $(this).prop('hidden', !allowed).prop('disabled', !allowed);
            });
            if (clearValue) {
                $('#group_id').val('');
            }
            $('#groupWrapper').show();
            $('#groupAsterisk').removeClass('d-none');
        }

        // T372: section ka default group ho to Group set + read-only (disabled); default nahi = pehle jaisa editable.
        // Disabled select ki .val() milti hai; submit par sab disabled re-enable hote hain (section 6)
        function applySectionDefaultGroup() {
            let dg = $('#section_id option:selected').attr('data-group');
            if (dg && $('#groupWrapper').is(':visible') && $('#group_id option[value="' + dg + '"]').length) {
                $('#group_id').val(String(dg)).prop('disabled', true);
            } else {
                $('#group_id').prop('disabled', false);
            }
        }

        // T372: section badalne par us section ka default group auto-fill + lock; default na ho to group khali, editable
        $('#section_id').on('change', function() {
            let dg = $(this).find('option:selected').data('group');
            if ($('#groupWrapper').is(':visible')) {
                $('#group_id').val(dg ? String(dg) : '');
            }
            applySectionDefaultGroup();
        });

        // Listeners for manual changes across structural selects
        $(document).on('change', "select[name='section_id'], select[name='group_id']", function() {
            $('#roll_number').val('Updating Engine...');
            triggerIdentifierEngine();
        });

        function showTemporaryFeeStructure() {
            $('#fee_structure_card').removeClass('d-none');
            $('#fee_loader').addClass('d-none');

            let temporaryHtml = `
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Fee Head</th>
                            <th>Type</th>
                            <th class="text-end">Amount (PKR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><span class="fw-bold text-dark dark-readable">Tuition Fee</span></td>
                            <td><span class="badge bg-success">Monthly</span></td>
                            <td class="text-end fw-bold">--- (Pending Fee CRUD)</td>
                        </tr>
                    </tbody>
                </table>
            </div>`;
            $('#fee_structure_container').html(temporaryHtml);
        }

        function hideFeeCard() {
            $('#fee_structure_card').addClass('d-none');
            $('#fee_structure_container').empty();
        }

        // --- 3. GUARDIAN SYNCHRONIZATION ---
        function handleGuardianSync() {
            if ($('#sibling-alert-banner').length > 0) {
                return;
            }

            var selection = $('.g-check:checked').val();
            var fatherName = $('#father_name').val();
            var fatherPhone = $('#father_phone').val();
            var motherName = $('#mother_name').val();
            var motherPhone = $('#mother_phone').val();

            var gName = $('#guardian_name');
            var gPhone = $('#guardian_phone');
            var gRelation = $('#guardian_relation');
            var gPhoto = $('#guardian_photo');

            if (selection === 'father') {
                gName.val(fatherName).attr('readonly', true);
                gPhone.val(fatherPhone).attr('readonly', true);
                gRelation.val('Father').attr('readonly', true);
                gPhoto.attr('disabled', true);
                gPhoto.closest('.col-md-4').css('opacity', '0.5');
            } else if (selection === 'mother') {
                gName.val(motherName).attr('readonly', true);
                gPhone.val(motherPhone).attr('readonly', true);
                gRelation.val('Mother').attr('readonly', true);
                gPhoto.attr('disabled', true);
                gPhoto.closest('.col-md-4').css('opacity', '0.5');
            } else {
                gName.attr('readonly', false);
                gPhone.attr('readonly', false);
                gRelation.attr('readonly', false);
                gPhoto.attr('disabled', false);
                gPhoto.closest('.col-md-4').css('opacity', '1');
            }
        }

        $(document).on('input', '#father_name, #father_phone, #mother_name, #mother_phone', handleGuardianSync);
        $('.g-check').on('change', handleGuardianSync);

        // --- 4. IMAGE PREVIEW ---
        $('#student_photo').on('change', function() {
            if (this.files && this.files[0]) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    $('#student_preview').attr('src', e.target.result);
                }
                reader.readAsDataURL(this.files[0]);
            }
        });

        // Parent photos + CNIC images: file select hote hi preview update
        var previewMap = {
            '#father_photo': '#father_preview',
            '#mother_photo': '#mother_preview',
            '#guardian_photo': '#guardian_preview',
            '#father_cnic_front': '#father_cnic_front_preview',
            '#father_cnic_back': '#father_cnic_back_preview',
            '#mother_cnic_front': '#mother_cnic_front_preview',
            '#mother_cnic_back': '#mother_cnic_back_preview'
        };
        $.each(previewMap, function(inputSel, previewSel) {
            $(inputSel).on('change', function() {
                if (this.files && this.files[0]) {
                    var reader = new FileReader();
                    reader.onload = function(e) {
                        $(previewSel).attr('src', e.target.result);
                    }
                    reader.readAsDataURL(this.files[0]);
                }
            });
        });

        // --- 5. SIBLING AUTO-FETCH ENGINE ---
        // Student ke apne parent ka CNIC + data (page load par) — sibling CNIC se wapas aane par restore ke liye
        var originalParentCnic = @json($student->parent ? $student->parent->father_cnic : '');
        @php
            $originalParentData = $student->parent ? $student->parent->only(['father_name', 'father_phone', 'mother_name', 'mother_phone', 'mother_cnic', 'guardian_name', 'guardian_relation', 'guardian_phone', 'guardian_email', 'guardian_address', 'is_guardian']) : [];
        @endphp
        var originalParentData = @json($originalParentData);
        var siblingDataLoaded = false; // true jab doosre parent ka data form mein load ho chuka ho
        var siblingLoadedCnic = ''; // jis sibling CNIC ka data load hua (toastr dobara na aaye)

        // Sibling relink state mein "If Guardian is" radios lock — disabled nahi (disabled radio submit nahi hota)
        $('.g-check').on('click', function(e) {
            if (siblingDataLoaded) {
                e.preventDefault();
            }
        });

        var parentFileInputs = '#father_photo, #mother_photo, #father_cnic_front, #father_cnic_back, #mother_cnic_front, #mother_cnic_back';
        var parentTextFields = ['father_name', 'father_phone', 'mother_name', 'mother_phone', 'mother_cnic', 'guardian_name', 'guardian_relation', 'guardian_phone', 'guardian_email', 'guardian_address'];

        // Doosre (sibling) parent ka data locked fields mein dikhao — save par sirf student relink hota hai
        function loadSiblingParentData(data, cnicValue) {
            if (siblingLoadedCnic !== cnicValue) {
                toastr.info('Student will be linked to existing parent: ' + $('<div>').text(data.father_name || '').html() + '. Parent details will not change.');
                siblingLoadedCnic = cnicValue;
            }
            $.each(parentTextFields, function(i, name) {
                $('#' + name).val(data[name] || '');
            });
            if (data.is_guardian) {
                $('.g-check[value="' + data.is_guardian + '"]').prop('checked', true);
            }
            $('#guardian_password, #guardian_password_confirmation').val('').prop('disabled', true);
            if ($('.locked-lbl').length === 0) {
                $(parentFileInputs + ', #guardian_photo')
                    .prop('disabled', true)
                    .val('')
                    .closest('.col-md-4')
                    .css('opacity', '0.55')
                    .find('label').append(' <span class="badge bg-secondary text-white locked-lbl" style="font-size:9px;">Linked</span>');
            }
            siblingDataLoaded = true;
        }

        // Apne parent ka original data wapas (CNIC original par ya naye/unknown CNIC par)
        function restoreOriginalParentData() {
            if (!siblingDataLoaded) {
                return;
            }
            $.each(parentTextFields, function(i, name) {
                $('#' + name).val(originalParentData[name] || '');
            });
            if (originalParentData.is_guardian) {
                $('.g-check[value="' + originalParentData.is_guardian + '"]').prop('checked', true);
            }
            $('.locked-lbl').remove();
            $(parentFileInputs).prop('disabled', false).closest('.col-md-4').css('opacity', '1');
            // Guardian photo sirf tab enabled jab guardian "other" ho (page ki default state)
            var guardianPhotoOff = originalParentData.is_guardian !== 'other';
            $('#guardian_photo').prop('disabled', guardianPhotoOff).closest('.col-md-4').css('opacity', guardianPhotoOff ? '0.5' : '1');
            $('#guardian_password,#guardian_password_confirmation').prop('disabled', false);
            siblingDataLoaded = false;
            siblingLoadedCnic = '';
        }

        function checkParentSibling(cnicValue) {
            if (cnicValue.length >= 13) {
                $.ajax({
                    url: "{{ route('students.checkParent', ':cnic') }}".replace(':cnic', encodeURIComponent(cnicValue)),
                    type: 'GET',
                    dataType: 'json',
                    success: function(response) {
                        if (response.success && response.sibling_detected) {
                            var isOtherParent = cnicValue !== originalParentCnic;
                            if (isOtherParent) {
                                loadSiblingParentData(response.parent_data, cnicValue);
                            } else {
                                restoreOriginalParentData();
                            }
                            $('#sibling-alert-banner').remove();
                            $('.parent-details-heading').after(`
                                <div id="sibling-alert-banner" class="alert alert-info d-flex align-items-center shadow-sm p-3 mb-4" role="alert">
                                    <i class="bx bx-group me-2" style="font-size:24px;"></i>
                                    <div>
                                        <strong>Sibling Connection Matrix:</strong> ${isOtherParent ? 'This student will be linked to the existing parent profile below. Parent details are not changed.' : 'Parent profile mapped with secondary database clusters.'}
                                    </div>
                                </div>
                            `);
                            $('#father_name, #father_phone, #mother_name, #mother_phone, #mother_cnic, #guardian_name, #guardian_relation, #guardian_phone, #guardian_email, #guardian_address').prop('readonly', true);
                        } else {
                            resetSiblingStructuralSync();
                        }
                    }
                });
            }
        }

        $('#father_cnic').on('blur keyup', function() {
            checkParentSibling($(this).val().trim());
        });

        function resetSiblingStructuralSync() {
            restoreOriginalParentData();
            $('#sibling-alert-banner').remove();
            $('.locked-lbl').remove();
            $('#father_name, #father_phone, #mother_name, #mother_phone, #mother_cnic, #guardian_name, #guardian_relation, #guardian_phone, #guardian_email, #guardian_address').prop('readonly', false);
            $('.g-check').prop('disabled', false);
            handleGuardianSync(); 
        }

        // --- 6. SAFE FORM SUBMISSION ---
        $('#studentAdmissionForm').on('submit', function(e) {
            e.preventDefault();
            $(':disabled', this).prop('disabled', false);
            $('[readonly]', this).prop('readonly', false);
            toastr.info("Updating academic record blueprints...", "System Action");
            this.submit();
        });

        // --- 7. INITIAL HYDRATION ON PAGE LOAD (SAFE CHECK) ---
        // Agar load par fields khali hain (jaise create form), tab engine chalega. 
        // Agar Roll No pehle se mojood hai database wala, to use safe rakha jayega.
        if($('#class_id').val()) {
            applyGroupField($('#class_id').val(), false); // T372: saved group rehta hai, sirf wrapper show/hide
            applySectionDefaultGroup(); // T372: section ka default ho to load par bhi lock (saved group alag ho to default dikhta hai)
        }
        
        // Edit page par load par engine kabhi nahi chalta — DB ke admission_no/roll_no hi rehte hain
        if ($("select[name='class_id']").val() && $("select[name='section_id']").val()) {
            showTemporaryFeeStructure();
        }

        if($('#father_cnic').val()) {
            checkParentSibling($('#father_cnic').val().trim());
        }
        handleGuardianSync();

        // --- 8. BACKEND VALIDATION ERRORS (create page jaisa toastr + pehle error tak scroll) ---
        let validationErrors = @json($errors->all());
        if (validationErrors && validationErrors.length > 0) {
            toastr.error(validationErrors.map(function(msg) { return $("<div>").text(msg).html(); }).join("<br>"), "Validation Error", {timeOut: 8000});

            validationErrors.forEach(function(error) {
                console.error("SmartSchool Validation Error: " + error);
            });

            // Sirf PEHLE error wala accordion section kholo (data-bs-parent baqi band kar deta hai) aur us field tak scroll
            let firstError = $('.is-invalid').first();
            if (firstError.length) {
                let scrollToError = function() {
                    $('html, body').animate({ scrollTop: Math.max(firstError.offset().top - 120, 0) }, 300);
                    firstError.trigger('focus');
                };
                let errorPanel = firstError.closest('.accordion-collapse');
                if (errorPanel.length && !errorPanel.hasClass('show')) {
                    errorPanel.one('shown.bs.collapse', scrollToError);
                    bootstrap.Collapse.getOrCreateInstance(errorPanel[0]).show();
                } else {
                    scrollToError();
                }
            }
        }

        // Password show/hide eye toggle (create page jaisa)
        $('.toggle-password').on('click', function() {
            var target = $('#' + $(this).data('target'));
            var icon = $(this).find('i');

            if (target.attr('type') === 'password') {
                target.attr('type', 'text');
                icon.removeClass('bx-hide').addClass('bx-show');
            } else {
                target.attr('type', 'password');
                icon.removeClass('bx-show').addClass('bx-hide');
            }
        });

        // Field change/input par us ka is-invalid aur error text hata do (input, select, file, input-group sab)
        $(document).on('input change', '.is-invalid', function() {
            let field = $(this);
            field.removeClass('is-invalid');
            field.nextAll('.invalid-feedback').first().remove();
            field.closest('.input-group').nextAll('.invalid-feedback').first().remove();
        });

        // --- DISCOUNT CARD: add / remove via AJAX (main update form ko touch nahi karta) ---
        const editDiscountStoreUrl = @json(route('students.discounts.store', $student->id));
        const editDiscountDestroyUrl = @json(route('students.discounts.destroy', [$student->id, 0]));
        const editScholarshipCategoryId = @json($scholarshipCategoryId);

        function editDiscountAlert(text) {
            Swal.fire({
                title: 'Not allowed',
                text: text,
                icon: 'warning',
                confirmButtonText: 'OK',
                buttonsStyling: false,
                customClass: {
                    popup: 'fee-assignment-swal',
                    confirmButton: 'btn btn-primary btn-sm'
                }
            });
        }

        function editDiscountIsScholarship($opt) {
            return editScholarshipCategoryId && $opt.data('policy-type') === 'category' && Number($opt.data('category-id')) === Number(editScholarshipCategoryId);
        }

        function editDiscountConflict($opt) {
            if ($opt.data('policy-type') === 'sibling' && $('.edit-discount-row[data-scholarship="1"]').length > 0) {
                return 'Remove the scholarship first.';
            }
            if (editDiscountIsScholarship($opt) && $('.edit-discount-row[data-sibling="1"]').length > 0) {
                return 'Remove the sibling discount first.';
            }
            return '';
        }

        // Add ke 422 error ka field-level red border + text hatao
        function editDiscountClearErrors() {
            $('#editDiscountPolicy, #editDiscountAmount, #editDiscountRemarks').removeClass('is-invalid').nextAll('.invalid-feedback').remove();
        }

        // Fees were recalculated on the server: fetch this page again and swap only the Fee Structure Allocation card
        function editReloadFeeAllocation() {
            $.get(window.location.href).done(function(html) {
                let $fresh = $('<div>').append($.parseHTML(html)).find('#edit_fee_allocation_card');
                if ($fresh.length) {
                    $('#edit_fee_allocation_card').replaceWith($fresh);
                }
            });
        }

        function editDiscountSyncEmptyRow() {
            $('#editDiscountEmptyRow').toggleClass('d-none', $('.edit-discount-row').length > 0);
        }

        $('#editDiscountPolicy').on('change', function() {
            editDiscountClearErrors(); // doosri policy chunne par purane errors hat jayen
            let $opt = $(this).find('option:selected');
            if (!$(this).val()) {
                $('#editDiscountAmountWrap').addClass('d-none');
                $('#editDiscountAmount').val('');
                return;
            }

            let conflict = editDiscountConflict($opt);
            if (conflict) {
                $(this).val('');
                $('#editDiscountAmountWrap').addClass('d-none');
                editDiscountAlert(conflict);
                return;
            }

            // Amount sirf fixed policy ke liye; scholarship (fixed) mein zaroori
            let isFixed = $opt.data('discount-type') === 'fixed';
            $('#editDiscountAmountWrap').toggleClass('d-none', !isFixed);
            $('#editDiscountAmountReq').toggleClass('d-none', !(isFixed && editDiscountIsScholarship($opt)));
            if (!isFixed) {
                $('#editDiscountAmount').val('');
            }
        });

        // Enter dabane se main form submit na ho: Add button chale
        $('#editDiscountAmount, #editDiscountRemarks').on('keydown', function(e) {
            if (e.which === 13) {
                e.preventDefault();
                $('#editDiscountAddBtn').trigger('click');
            }
        });

        $('#editDiscountAddBtn').on('click', function() {
            let $btn = $(this);
            let policyId = $('#editDiscountPolicy').val();
            if (!policyId) {
                toastr.error('Please select a discount policy.');
                return;
            }

            editDiscountClearErrors();
            $btn.prop('disabled', true);
            $.post(editDiscountStoreUrl, {
                discount_policy_id: policyId,
                amount: $('#editDiscountAmountWrap').hasClass('d-none') ? '' : $('#editDiscountAmount').val(),
                remarks: $('#editDiscountRemarks').val()
            }).done(function(res) {
                let d = res.discount;
                let $tr = $('<tr class="edit-discount-row">')
                    .attr('data-id', d.id)
                    .attr('data-sibling', d.is_sibling ? 1 : 0)
                    .attr('data-scholarship', d.is_scholarship ? 1 : 0);
                $tr.append($('<td>').text(d.policy));
                $tr.append($('<td>').append($('<span class="badge bg-secondary-subtle text-secondary text-uppercase">').text(d.type)));
                $tr.append($('<td>').text(d.fee_type));
                $tr.append($('<td class="text-end">').text(d.value_label));
                $tr.append($('<td>').text(d.remarks || '-'));
                $tr.append($('<td>').append($('<span class="badge bg-success-subtle text-success">').text('Active')));
                $tr.append($('<td class="text-center">').append($('<button type="button" class="btn btn-danger btn-sm edit-discount-remove">').attr('data-id', d.id).text('Remove')));
                $('#editDiscountRows').append($tr);

                $('#editDiscountPolicy').val('');
                $('#editDiscountAmount, #editDiscountRemarks').val('');
                $('#editDiscountAmountWrap').addClass('d-none');
                editDiscountSyncEmptyRow();
                toastr.success(res.message);
                editReloadFeeAllocation();
            }).fail(function(xhr) {
                let message = 'Something went wrong.';
                if (xhr.responseJSON && xhr.responseJSON.errors) {
                    message = Object.values(xhr.responseJSON.errors)[0][0];

                    // Error key ke hisab se related field ko is-invalid + text (toastr bhi dikhta hai)
                    let editDiscountFieldMap = {
                        discount_policy_id: '#editDiscountPolicy',
                        amount: '#editDiscountAmount',
                        remarks: '#editDiscountRemarks'
                    };
                    $.each(xhr.responseJSON.errors, function(key, messages) {
                        let $field = $(editDiscountFieldMap[key] || '');
                        if ($field.length) {
                            $field.addClass('is-invalid').after($('<div class="invalid-feedback">').text(messages[0]));
                        }
                    });
                } else if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }
                toastr.error(message);
            }).always(function() {
                $btn.prop('disabled', false);
            });
        });

        $(document).on('click', '.edit-discount-remove', function() {
            let id = $(this).data('id');
            let $row = $(this).closest('tr');

            Swal.fire({
                title: 'Remove this discount?',
                text: 'Fees already generated keep their stored discount.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, Remove',
                cancelButtonText: 'Cancel',
                buttonsStyling: false,
                customClass: {
                    popup: 'fee-assignment-swal',
                    confirmButton: 'btn btn-danger btn-sm',
                    cancelButton: 'btn btn-secondary btn-sm'
                }
            }).then(function(result) {
                if (!result.isConfirmed) {
                    return;
                }
                $.ajax({
                    url: editDiscountDestroyUrl.replace(/\/0$/, '/' + id),
                    type: 'DELETE'
                }).done(function(res) {
                    $row.remove();
                    editDiscountSyncEmptyRow();
                    toastr.success(res.message);
                    editReloadFeeAllocation();
                }).fail(function(xhr) {
                    toastr.error(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Something went wrong.');
                });
            });
        });
    });
</script>
@endpush