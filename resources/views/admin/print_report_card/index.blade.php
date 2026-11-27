@extends($current_layout)

@section('content')

<x-breadcrumb :items="[
        ['label' => 'Examination', 'url' => '#'],
        ['label' => 'Print Report Card', 'url' => route('print_report_card.index')],
    ]" />

<div class="card">
    <div class="card-header">
        <h5 class="fw-semi-bold text-primary mb-0">Print Report Card</h5>
    </div>
    <div class="card-body">

        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label class="form-label" for="exam_id">Exam <span class="text-danger">*</span></label>
                <select id="exam_id" class="form-select form-select-sm">
                    <option value="">Select Exam</option>
                    @foreach($exams as $exam)
                        <option value="{{ $exam->id }}">{{ $exam->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label" for="class_id">Class <span class="text-danger">*</span></label>
                <select id="class_id" class="form-select form-select-sm">
                    <option value="">Select Class</option>
                    @foreach($classes as $class)
                        <option value="{{ $class->id }}">{{ $class->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label" for="section_id">Section <span class="text-danger">*</span></label>
                <select id="section_id" class="form-select form-select-sm" disabled>
                    <option value="">Select Class First</option>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label" for="template_id">Report Card Template <span class="text-danger">*</span></label>
                <select id="template_id" class="form-select form-select-sm">
                    <option value="">Select Template</option>
                    @foreach($templates as $template)
                        <option value="{{ $template->id }}">{{ $template->template_name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- old: #studentsWrapper (select all + table) and #emptyState sat inside this card body and were filled on Exam / Section change; now a Search button + a results card below (same as Print Marksheet) --}}

    </div>
    <div class="card-footer bg-transparent text-end">
        <button type="button" class="btn btn-sm btn-primary px-4" id="searchBtn">
            <i class="bx bx-search"></i> Search
        </button>
    </div>
</div>

{{-- Results card: appears only after Search --}}
<div class="card mt-3 d-none" id="studentsWrapper">
    <div class="card-header d-flex justify-content-between align-items-center bg-transparent">
        <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" id="selectAll">
            <label class="form-check-label" for="selectAll">Select All</label>
        </div>
        <button type="button" class="btn btn-success btn-sm px-3" id="printBtn">
            <i class="bx bx-printer"></i> Generate &amp; Print
        </button>
    </div>
    <div class="card-body">
        <table id="studentsTable" class="table table-bordered w-100">
            <thead>
                <tr>
                    <th width="40"></th>
                    <th>Photo</th>
                    <th>Admission No</th>
                    <th>Roll No</th>
                    <th>Student Name</th>
                    <th>Father Name</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<div id="emptyState" class="alert alert-danger d-none mt-3">
    <i class="bx bx-error-circle"></i> No published results found for this selection.
</div>

{{-- hidden form used to submit selected enrollment_ids + open print view in a new tab --}}
<form id="printForm" action="{{ route('print_report_card.generate') }}" method="POST" target="_blank">
    @csrf
    <input type="hidden" name="exam_id" id="form_exam_id">
    <input type="hidden" name="class_id" id="form_class_id">
    <input type="hidden" name="template_id" id="form_template_id">
    <div id="enrollmentIdsWrapper"></div>
</form>

@endsection

@push('scripts')
<script>
    $(function () {

        function resetStudents() {
            $('#studentsWrapper').addClass('d-none');
            $('#emptyState').addClass('d-none');
            $('#studentsTable tbody').empty();
        }

        // ---------- Class -> Sections ----------
        $('#class_id').on('change', function () {
            const classId = $(this).val();
            resetStudents();

            const $section = $('#section_id');
            $section.prop('disabled', true).html('<option value="">Loading...</option>');

            if (!classId) {
                $section.html('<option value="">Select Class First</option>');
                return;
            }

            $.get(`{{ url('print-report-card/get-sections') }}/${classId}`, function (sections) {
                let options = '<option value="">Select Section</option>';
                sections.forEach(s => options += `<option value="${s.id}">${s.name}</option>`);
                $section.html(options).prop('disabled', false);
            }).fail(function () {
                toastr.error('Unable to load sections.');
            });
        });

        // ---------- Exam/Class/Section -> Students ----------
        // T346: rows load only when Search is clicked (old: loadStudents ran on Exam / Section change)
        function loadStudents() {
            const examId = $('#exam_id').val();
            const classId = $('#class_id').val();
            const sectionId = $('#section_id').val();

            resetStudents();
            if (!examId || !classId || !sectionId || !$('#template_id').val()) {
                toastr.error('Please select Exam, Class, Section and Template.');
                return;
            }

            const $btn = $('#searchBtn').prop('disabled', true);
            const originalHtml = $btn.html();
            $btn.html('<span class="spinner-border spinner-border-sm"></span> Searching...');

            $.post("{{ route('print_report_card.get_students') }}", {
                _token: "{{ csrf_token() }}",
                exam_id: examId,
                class_id: classId,
                section_id: sectionId,
            }, function (students) {
                if (!students.length) {
                    $('#emptyState').removeClass('d-none');
                    return;
                }

                let rows = '';
                students.forEach(s => {
                    rows += `<tr>
                        <td><input type="checkbox" class="form-check-input student-check" value="${s.id}"></td>
                        <td><img src="${s.photo}" alt="" style="width:36px;height:36px;object-fit:cover;border-radius:50%;"></td>
                        <td>${s.admission_no || '-'}</td>
                        <td>${s.roll_no || '-'}</td>
                        <td>${s.name || '-'}</td>
                        <td>${s.father_name || '-'}</td>
                    </tr>`;
                });

                $('#studentsTable tbody').html(rows);
                $('#studentsWrapper').removeClass('d-none');
                $('#selectAll').prop('checked', false);
            }).fail(function () {
                toastr.error('Unable to load students.');
            }).always(function () {
                $btn.prop('disabled', false).html(originalHtml);
            });
        }

        $('#searchBtn').on('click', loadStudents);
        // a changed filter hides the old list, the user presses Search again
        $('#exam_id, #section_id, #template_id').on('change', resetStudents);

        // ---------- Select all ----------
        $(document).on('change', '#selectAll', function () {
            $('.student-check').prop('checked', $(this).is(':checked'));
        });

        // keep Select All in sync with the row checkboxes
        $(document).on('change', '.student-check', function () {
            const total = $('.student-check').length;
            const checked = $('.student-check:checked').length;
            $('#selectAll').prop('checked', total > 0 && total === checked);
        });

        // ---------- Generate & Print ----------
        $('#printBtn').on('click', function () {
            if ($('.student-check:checked').length === 0) {
                toastr.error('Please select at least one student.');
                return;
            }

            const templateId = $('#template_id').val();
            if (!templateId) {
                toastr.error('Please select a Report Card Template.');
                return;
            }

            $('#form_exam_id').val($('#exam_id').val());
            $('#form_class_id').val($('#class_id').val());
            $('#form_template_id').val(templateId);

            let inputs = '';
            $('.student-check:checked').each(function () {
                inputs += `<input type="hidden" name="enrollment_ids[]" value="${$(this).val()}">`;
            });
            $('#enrollmentIdsWrapper').html(inputs);

            $('#printForm').submit();
        });

    });
</script>
@endpush