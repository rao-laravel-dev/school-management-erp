@extends($current_layout)

@section('content')

<x-breadcrumb :items="[
        ['label' => 'Examination', 'url' => '#'],
        ['label' => 'Design Report Template', 'url' => route('report_card_template.index')],
    ]" />

<div class="row">

    {{-- LEFT: Add / Edit form --}}
    <div class="col-md-5">
        <div class="card">
            <div class="card-header">
                <h5 class="fw-semi-bold text-primary mb-0" id="formTitle">Add Report Card Template</h5>
            </div>
            <div class="card-body">
                <form id="reportCardTemplateForm" enctype="multipart/form-data">
                    <input type="hidden" name="id" id="template_id">

                    <div class="mb-2">
                        <label class="form-label" for="template_name">Template Name <span class="text-danger">*</span></label>
                        <input type="text" name="template_name" id="template_name"
                               class="form-control form-control-sm" placeholder="e.g. Junior Report Card">
                        <div class="invalid-feedback" id="template_name_error"></div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label" for="body_text">Body Text <span class="text-danger">*</span></label>
                        <textarea name="body_text" id="body_text" rows="3" class="form-control form-control-sm"
                                  placeholder="Use tags like [name] [father_name] [class] [section] [roll_number]"></textarea>
                        <div class="invalid-feedback" id="body_text_error"></div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label" for="footer_text">Footer Text <span class="text-danger">*</span></label>
                        <textarea name="footer_text" id="footer_text" rows="2" class="form-control form-control-sm"
                                  placeholder="e.g. This is a computer generated report card and does not require a signature."></textarea>
                        <div class="invalid-feedback" id="footer_text_error"></div>
                    </div>

                    {{-- T346: "Printed on" line, show/hide only (the date printed is always today); ticked for a new template, saved templates keep their own value --}}
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="show_printing_date" id="show_printing_date" checked>
                        <label class="form-check-label" style="cursor:pointer;" for="show_printing_date">Show "Printed on" date (always today's date)</label>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label" for="header_image">Header Image</label>
                            <input type="file" name="header_image" id="header_image" class="form-control form-control-sm">
                            <div class="invalid-feedback" id="header_image_error"></div>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="background_image">Background Image</label>
                            <input type="file" name="background_image" id="background_image" class="form-control form-control-sm">
                            <div class="invalid-feedback" id="background_image_error"></div>
                        </div>
                    </div>

                    {{-- T346: background position / size / opacity --}}
                    @include('partials.exam_print.background_fields')

                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label" for="left_sign">Left Sign</label>
                            <input type="file" name="left_sign" id="left_sign" class="form-control form-control-sm">
                            <div class="invalid-feedback" id="left_sign_error"></div>
                        </div>
                        <div class="col-4">
                            <label class="form-label" for="middle_sign">Middle Sign</label>
                            <input type="file" name="middle_sign" id="middle_sign" class="form-control form-control-sm">
                            <div class="invalid-feedback" id="middle_sign_error"></div>
                        </div>
                        <div class="col-4">
                            <label class="form-label" for="right_sign">Right Sign</label>
                            <input type="file" name="right_sign" id="right_sign" class="form-control form-control-sm">
                            <div class="invalid-feedback" id="right_sign_error"></div>
                        </div>
                    </div>

                    <hr>
                    <label class="form-label fw-semi-bold">Student Info Fields</label>
                    <div class="row mb-2">
                        @foreach([
                            'show_name' => 'Name', 'show_father_name' => 'Father Name',
                            'show_mother_name' => 'Mother Name', 'show_admission_no' => 'Admission No',
                            'show_roll_number' => 'Roll Number', 'show_photo' => 'Photo',
                            'show_class' => 'Class', 'show_section' => 'Section', 'show_dob' => 'Date Of Birth',
                        ] as $field => $label)
                            <div class="col-md-4">
                                <div class="form-check form-switch">
                                    {{-- old: unticked; T346 R2: a new template starts with every field on --}}
                                    <input class="form-check-input" type="checkbox" name="{{ $field }}" id="{{ $field }}" checked>
                                    <label class="form-check-label" style="cursor:pointer;" for="{{ $field }}">{{ $label }}</label>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <hr>
                    <label class="form-label fw-semi-bold">Report Card Sections</label>
                    <div class="row mb-3">
                        @foreach([
                            'show_attendance_summary' => 'Attendance Summary',
                            'show_co_curricular' => 'Co-Curricular',
                            'show_behavioral' => 'Behavioral',
                            'show_class_teacher_remark' => 'Class Teacher Remark',
                        ] as $field => $label)
                            <div class="col-md-6">
                                <div class="form-check form-switch">
                                    {{-- old: unticked --}}
                                    <input class="form-check-input" type="checkbox" name="{{ $field }}" id="{{ $field }}" checked>
                                    <label class="form-check-label" style="cursor:pointer;" for="{{ $field }}">{{ $label }}</label>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- T346 R2: Report Card extras (Modern and Formal); ticked for a new template, saved templates keep their own values --}}
                    <label class="form-label fw-semi-bold">Extra Sections (Modern and Formal)</label>
                    <div class="row mb-3">
                        @foreach([
                            'show_subject_details' => 'Grade + Pass/Fail per subject',
                            'show_summary_boxes' => 'Summary boxes (%, Grade, Result, Position)',
                            'show_grade_scale' => 'Grade scale table',
                            'show_principal_remark' => 'Principal Remark',
                            'show_promotion_status' => 'Promotion Status',
                            'show_parent_sign' => 'Parent / Guardian signature',
                        ] as $field => $label)
                            <div class="col-md-6">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="{{ $field }}" id="{{ $field }}" checked>
                                    <label class="form-check-label" style="cursor:pointer;" for="{{ $field }}">{{ $label }}</label>
                                </div>
                            </div>
                        @endforeach
                        <small class="text-muted">The Classic design keeps its old layout and does not use these.</small>
                    </div>

                    <hr>
                    <label class="form-label fw-semi-bold">Design &amp; Branding</label>
                    <div class="mb-2">
                        <label class="form-label d-block">Design</label>
                        @foreach($designs as $key => $label)
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="design" id="design_{{ $key }}" value="{{ $key }}" {{ $key === 'modern' ? 'checked' : '' }}>
                            <label class="form-check-label" for="design_{{ $key }}">{{ $label }}</label>
                        </div>
                        @endforeach
                        <div class="invalid-feedback" id="design_error"></div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label" for="orientation">Orientation</label>
                        <select name="orientation" id="orientation" class="form-select form-select-sm">
                            @foreach($orientations as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <small id="orientationClassicNote" class="text-muted d-none">Classic design is portrait only</small>
                        <div class="invalid-feedback" id="orientation_error"></div>
                    </div>

                    <div class="mb-2">
                        <div class="form-check form-switch mb-1">
                            <input class="form-check-input" type="checkbox" id="use_theme_color" checked>
                            <label class="form-check-label" for="use_theme_color">Use school theme colour</label>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small" for="primary_color">Main colour</label>
                                <input type="color" name="primary_color" id="primary_color" class="form-control form-control-color w-100" value="{{ $themePrimary }}" disabled>
                                <div class="invalid-feedback" id="primary_color_error"></div>
                            </div>
                            <div class="col-6">
                                <label class="form-label small" for="accent_color">Accent colour</label>
                                <input type="color" name="accent_color" id="accent_color" class="form-control form-control-color w-100" value="{{ $themeAccent }}" disabled>
                                <div class="invalid-feedback" id="accent_color_error"></div>
                            </div>
                        </div>
                        <small class="text-muted">Colours apply to the Modern and Formal designs. Classic keeps its black and white look.</small>
                    </div>

                    @foreach([
                        'show_school_logo' => 'School logo (from Site Settings)',
                        'show_head_signature' => 'Principal signature, name and title (from Site Settings)',
                        'show_stamp' => 'School stamp (from Site Settings)',
                    ] as $field => $label)
                    <div class="form-check form-switch mb-1">
                        <input class="form-check-input" type="checkbox" name="{{ $field }}" id="{{ $field }}" checked>
                        <label class="form-check-label" style="cursor:pointer;" for="{{ $field }}">{{ $label }}</label>
                    </div>
                    @endforeach

                    @if($missingBranding)
                    <div class="alert alert-warning small py-2 mt-2 mb-2">
                        Principal signature or head name is not set in Site Settings, so that part prints blank.
                        @can('access-site-settings')
                        <a href="{{ route('site_setting.edit') }}">Open Site Settings</a>
                        @endcan
                    </div>
                    @endif

                    <div class="text-end mt-3">
                        <button type="button" id="resetFormBtn" class="btn btn-danger btn-sm px-3">Reset</button>
                        <button type="submit" class="btn btn-success btn-sm px-3" id="submitBtn">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- RIGHT: Live preview (T346 R2, same as Design Marksheet). old: the Sample Templates list was here; it is now in the row below --}}
    <div class="col-md-7">
        <div class="card" style="position: sticky; top: 70px; z-index: 2;">
            <div class="card-header">
                <h5 class="mb-0 fw-semi-bold text-primary">Live Preview</h5>
            </div>
            <div class="card-body">
                <div id="reportCardPreviewWrap" style="overflow: hidden; background: #eee; border-radius: 4px;">
                    <iframe id="reportCardPreview" title="Report card preview" style="width: 794px; height: 1123px; border: 0; transform-origin: top left;"></iframe>
                </div>
                <small class="text-muted d-block mt-1">Sample student, marks and attendance. A picture you just picked, including the background image, shows here before saving.</small>
            </div>
        </div>
    </div>

</div>

<div class="row mt-3">
    {{-- Saved templates list --}}
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="fw-semi-bold text-primary mb-0">Sample Templates</h5>
            </div>
            <div class="card-body">
                <table id="reportCardTemplateTable" class="table table-sm table-bordered w-100">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Template Name</th>
                            <th>Background</th>
                            @can('manage-report-card-template')
                                <th>Action</th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($report_card_templates as $i => $t)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td>{{ $t->template_name }}</td>
                                <td>
                                    @if($t->background_image)
                                        <img src="{{ $t->imageUrl('background_image') }}" width="40" height="30" class="rounded" style="border:1px solid #adb5bd; object-fit:cover;">
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                @can('manage-report-card-template')
                                    <td>
                                        <button type="button" class="btn btn-outline-primary btn-sm px-3 edit-btn" data-id="{{ $t->id }}">
                                            <i class="bx bx-edit"></i>
                                        </button>
                                        <button type="button" class="btn btn-outline-danger btn-sm px-3 delete-btn" data-id="{{ $t->id }}">
                                            <i class="bx bx-trash"></i>
                                        </button>
                                    </td>
                                @endcan
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

@endsection

@push('scripts')
<script>
    $(function () {

        @if($errors->any())
            toastr.error("{{ $errors->first() }}");
        @endif

        $('#reportCardTemplateTable').DataTable({
            @can('manage-report-card-template')
            columnDefs: [{ orderable: false, targets: -1 }],
            @endcan
            language: {
                emptyTable: '<div class="alert alert-danger text-center"><i class="bx bx-error-circle"></i> No data available in the table</div>'
            }
        });

        const toggleFields = [
            'show_name', 'show_father_name', 'show_mother_name',
            'show_admission_no', 'show_roll_number', 'show_photo',
            'show_class', 'show_section', 'show_dob',
            'show_attendance_summary', 'show_co_curricular',
            'show_behavioral', 'show_class_teacher_remark',
            // T346 R2
            'show_subject_details', 'show_summary_boxes', 'show_grade_scale',
            'show_principal_remark', 'show_promotion_status', 'show_parent_sign',
            'show_school_logo', 'show_head_signature', 'show_stamp',
            'show_printing_date'
        ];
        const imageFields = ['header_image', 'left_sign', 'middle_sign', 'right_sign', 'background_image'];
        const THEME_PRIMARY = @json($themePrimary);
        const THEME_ACCENT = @json($themeAccent);
        const PREVIEW_URL = "{{ route('report_card_template.live_preview') }}";

        // ===== T346 Background: Size row only for "Behind marks table"; % labels follow the sliders =====
        function syncBackground() {
            $('#bgSizeRow').toggleClass('d-none', $('#background_position').val() !== 'table');
            $('#background_size_val').text($('#background_size').val());
            $('#background_opacity_val').text($('#background_opacity').val());
        }
        $('#background_position, #background_size, #background_opacity').on('input change', syncBackground);
        // "Behind marks table" picked while the opacity is still 100: start at a watermark look (size 80, opacity 20). 'change' only, so Edit-fill never triggers it
        $('#background_position').on('change', function() {
            if (this.value === 'table' && parseInt($('#background_opacity').val(), 10) === 100) {
                $('#background_size').val(80);
                $('#background_opacity').val(20);
                syncBackground();
            }
        });

        // ===== Colours: "school theme colour" switch disables the two pickers (disabled = not sent = null in DB) =====
        function syncColors() {
            const useTheme = $('#use_theme_color').is(':checked');
            $('#primary_color, #accent_color').prop('disabled', useTheme);
            if (useTheme) {
                $('#primary_color').val(THEME_PRIMARY);
                $('#accent_color').val(THEME_ACCENT);
            }
        }
        $('#use_theme_color').on('change', syncColors);
        syncColors();

        // ===== Live preview (same as Design Marksheet): form values -> real print page with sample data, scaled inside the iframe =====
        let previewTimer = null;
        let previewToken = 0;
        const pendingUrls = {};

        function fitPreview() {
            const land = $('#orientation').val() === 'landscape';
            const frameW = land ? 1123 : 794;
            const frameH = land ? 794 : 1123;
            const wrap = $('#reportCardPreviewWrap');
            const maxH = Math.max(300, window.innerHeight - 160);
            const scale = Math.min(1, wrap.width() / frameW, maxH / frameH);
            $('#reportCardPreview').css({
                width: frameW + 'px',
                height: frameH + 'px',
                transform: 'scale(' + scale + ')',
                marginLeft: Math.max(0, (wrap.width() - frameW * scale) / 2) + 'px'
            });
            wrap.css('height', (frameH * scale) + 'px');
        }

        function applyPendingImages(frame) {
            const doc = frame.contentDocument;
            if (!doc) return;
            imageFields.forEach(function (f) {
                if (pendingUrls[f]) {
                    $(doc).find('img[data-preview-img="' + f + '"]').attr('src', pendingUrls[f]);
                }
            });
        }

        function loadPreview() {
            const token = ++previewToken;
            const data = $('#reportCardTemplateForm').serializeArray().filter(d => d.name !== 'id');
            data.push({ name: 'template_id', value: $('#template_id').val() });
            imageFields.forEach(function (f) {
                if (pendingUrls[f]) data.push({ name: 'pending_images[]', value: f });
            });

            $.ajax({
                url: PREVIEW_URL,
                method: 'POST',
                data: $.param(data),
                dataType: 'html'
            }).done(function (html) {
                if (token !== previewToken) return; // purana reply ignore
                const frame = $('#reportCardPreview')[0];
                frame.onload = function () { applyPendingImages(frame); };
                fitPreview();
                frame.srcdoc = html;
            }).fail(function (xhr) {
                if (token !== previewToken) return;
                let msg = 'Preview could not be loaded.';
                if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                    msg = Object.values(xhr.responseJSON.errors)[0][0];
                }
                toastr.clear();
                toastr.error(msg);
            });
        }

        function schedulePreview() {
            clearTimeout(previewTimer);
            previewTimer = setTimeout(loadPreview, 350);
        }

        // Image chuni to browser mein hi dikhao (save se pehle)
        imageFields.forEach(function (f) {
            $('#' + f).on('change', function () {
                if (pendingUrls[f]) {
                    URL.revokeObjectURL(pendingUrls[f]);
                    delete pendingUrls[f];
                }
                if (this.files && this.files.length) {
                    pendingUrls[f] = URL.createObjectURL(this.files[0]);
                }
            });
        });

        // Classic Report Card print is portrait only: disable the Landscape option (not the whole select, a disabled select is not submitted)
        function syncOrientation() {
            const classic = $('input[name="design"]:checked').val() === 'classic';
            $('#orientation option[value="landscape"]').prop('disabled', classic);
            if (classic && $('#orientation').val() === 'landscape') $('#orientation').val('portrait');
            $('#orientationClassicNote').toggleClass('d-none', !classic);
            fitPreview();
        }

        $('#reportCardTemplateForm').on('input change', schedulePreview);
        $('#orientation').on('change', fitPreview);
        $('input[name="design"]').on('change', syncOrientation);
        $(window).on('resize', fitPreview);
        fitPreview();
        syncOrientation();
        schedulePreview();

        function clearErrors() {
            $('#reportCardTemplateForm').find('.is-invalid').removeClass('is-invalid');
            $('#reportCardTemplateForm').find('.invalid-feedback').text('');
        }

        function resetForm() {
            $('#reportCardTemplateForm')[0].reset(); // HTML defaults = new template: every switch on, Modern, portrait
            $('#template_id').val('');
            $('#formTitle').text('Add Report Card Template');
            $('#submitBtn').text('Save');
            Object.keys(pendingUrls).forEach(function (k) { URL.revokeObjectURL(pendingUrls[k]); delete pendingUrls[k]; });
            $('#use_theme_color').prop('checked', true);
            syncColors();
            clearErrors();
            syncOrientation();
            syncBackground(); // form.reset() put the sliders back to full / 60 / 100
            fitPreview();
            schedulePreview();
        }

        $('#resetFormBtn').on('click', resetForm);

        // ---------- SAVE / UPDATE (same form, mode decided by whether id is set) ----------
        $('#reportCardTemplateForm').on('submit', function (e) {
            e.preventDefault();
            clearErrors();

            const id = $('#template_id').val();
            const formData = new FormData(this);
            toggleFields.forEach(f => formData.set(f, $(`#${f}`).is(':checked') ? 1 : 0));

            let url = "{{ route('report_card_template.save') }}";
            if (id) {
                url = `{{ url('report-card-template') }}/${id}`;
                formData.append('_method', 'PUT'); // file upload -> POST + spoofed method
            }

            const btn = $('#submitBtn').prop('disabled', true);

            $.ajax({
                url: url,
                method: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function (res) {
                    toastr.success(res.message);
                    setTimeout(() => location.reload(), 800);
                },
                error: function (xhr) {
                    if (xhr.status === 422) {
                        $.each(xhr.responseJSON.errors, function (key, messages) {
                            $(`#${key}`).addClass('is-invalid');
                            $(`#${key}_error`).text(messages[0]);
                        });
                        toastr.error(Object.values(xhr.responseJSON.errors)[0][0]);
                    } else {
                        console.error(xhr);
                        toastr.error('Something went wrong.');
                    }
                },
                complete: function () { btn.prop('disabled', false); }
            });
        });

        // ---------- EDIT: populate same form ----------
        $(document).on('click', '.edit-btn', function () {
            const id = $(this).data('id');
            clearErrors();

            $.get(`{{ url('report-card-template') }}/${id}/edit`, function (data) {
                $('#template_id').val(data.id);
                $('#template_name').val(data.template_name);
                $('#body_text').val(data.body_text);
                $('#footer_text').val(data.footer_text);

                toggleFields.forEach(f => $(`#${f}`).prop('checked', !!data[f]));

                // T346 R2 design fields (old rows: classic / portrait / theme colour)
                $(`input[name="design"][value="${data.design || 'classic'}"]`).prop('checked', true);
                $('#orientation').val(data.orientation || 'portrait');
                $('#use_theme_color').prop('checked', !data.primary_color && !data.accent_color);
                syncColors();
                if (data.primary_color) $('#primary_color').val(data.primary_color);
                if (data.accent_color) $('#accent_color').val(data.accent_color);
                Object.keys(pendingUrls).forEach(function (k) { URL.revokeObjectURL(pendingUrls[k]); delete pendingUrls[k]; });
                imageFields.forEach(function (f) { $('#' + f).val(''); });
                // T346 background settings
                $('#background_position').val(data.background_position || 'full');
                $('#background_size').val(data.background_size || 60);
                $('#background_opacity').val(data.background_opacity || 100);
                syncBackground();
                syncOrientation();
                fitPreview();
                schedulePreview();

                $('#formTitle').text('Edit Report Card Template');
                $('#submitBtn').text('Update');

                $('html, body').animate({ scrollTop: 0 }, 300);
            }).fail(function () {
                toastr.error('Unable to load template.');
            });
        });

        // ---------- DELETE ----------
        $(document).on('click', '.delete-btn', function () {
            const id = $(this).data('id');

            Swal.fire({
                title: 'Are you sure?',
                text: 'This template will be permanently deleted.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, delete it',
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: `{{ url('report-card-template') }}/${id}`,
                        method: 'DELETE',
                        dataType: 'json',
                        success: function (res) {
                            toastr.success(res.message);
                            setTimeout(() => location.reload(), 800);
                        },
                        error: function (xhr) {
                            if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.needs_confirm) {
                                // Template print history me use hua hai: confirm ke baad force=1 ke saath dobara bhejo
                                Swal.fire({
                                    title: 'Are you sure?',
                                    text: xhr.responseJSON.message,
                                    icon: 'warning',
                                    showCancelButton: true,
                                    confirmButtonText: 'Yes, delete both',
                                }).then((confirmResult) => {
                                    if (confirmResult.isConfirmed) {
                                        $.ajax({
                                            url: `{{ url('report-card-template') }}/${id}?force=1`,
                                            method: 'DELETE',
                                            dataType: 'json',
                                            success: function (res) {
                                                toastr.success(res.message);
                                                setTimeout(() => location.reload(), 800);
                                            },
                                            error: function (xhr2) {
                                                toastr.error((xhr2.responseJSON && xhr2.responseJSON.message) || 'Unable to delete template.');
                                            }
                                        });
                                    }
                                });
                                return;
                            }
                            toastr.error((xhr.responseJSON && xhr.responseJSON.message) || 'Unable to delete template.');
                        }
                    });
                }
            });
        });

    });
</script>
@endpush