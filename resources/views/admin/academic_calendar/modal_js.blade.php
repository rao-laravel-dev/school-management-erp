{{-- Event Add/Edit modals ka shared JS (index + calendar page). Page apna Edit-fill khud karta hai: fillEditEvent(data) --}}
<script>
    // AJAX error text: 419 session, 403 permission, warna server message
    function evErrorMessage(xhr) {
        if (xhr.status === 419) return 'Session expired. Please reload the page and try again.';
        if (xhr.status === 403) return 'You are not allowed to do this.';
        if (xhr.responseJSON && xhr.responseJSON.message) return xhr.responseJSON.message;
        return 'Something went wrong! (' + xhr.status + ')';
    }

    function evClearErrors(form) {
        form.find('.is-invalid').removeClass('is-invalid');
        form.find('.border-danger').removeClass('border-danger');
        form.find('.ev-feedback').remove();
    }

    function evShowErrors(form, errors) {
        evClearErrors(form);
        $.each(errors, function(key, val) {
            if (key === 'event_type_id') { // radio group: box ke neeche line, type boxes red
                let box = form.find('[data-field="event_type_id"]');
                box.find('.form-check').addClass('border-danger');
                box.after($('<div class="ev-feedback text-danger small mt-1"></div>').text(val[0]));
                return;
            }
            let input = form.find('[name="' + key + '"]').first();
            if (input.length) {
                input.addClass('is-invalid');
                input.after($('<div class="ev-feedback invalid-feedback"></div>').text(val[0]));
            }
        });
    }

    // Red field input/select karte hi normal
    $('#addEventModal, #editEventModal').on('input change', '.is-invalid', function() {
        $(this).removeClass('is-invalid').nextAll('.ev-feedback').first().remove();
    });
    $('#addEventModal, #editEventModal').on('change', 'input[name="event_type_id"]', function() {
        let box = $(this).closest('[data-field]');
        box.find('.form-check').removeClass('border-danger');
        box.next('.ev-feedback').remove();
    });
    $('#addEventModal, #editEventModal').on('hidden.bs.modal', function() {
        evClearErrors($(this).find('form'));
    });
    $('#addEventModal').on('show.bs.modal', function() {
        // calendar dateClick pehle se dates bhar sakta hai: wahan reset skip (flag)
        if (window.evKeepPrefill) { window.evKeepPrefill = false; return; }
        $('#addEventForm')[0].reset();
    });

    function evSubmit(form, modal) {
        let btn = form.find('button[type="submit"]');
        btn.prop('disabled', true);
        $.ajax({
            url: form.attr('action'),
            type: 'POST',
            data: form.serialize(),
            dataType: 'json',
            success: function(response) {
                if (response.status) {
                    toastr.success(response.message);
                    $(modal).modal('hide');
                    setTimeout(() => location.reload(), 800);
                }
            },
            error: function(xhr) {
                if (xhr.status === 422) {
                    let errors = xhr.responseJSON.errors;
                    let first = '';
                    $.each(errors, function(key, val) {
                        if (!first) first = val[0]; // sirf pehla error, ek hi toastr
                    });
                    evShowErrors(form, errors);
                    toastr.error(first, 'Validation Error!');
                } else {
                    toastr.error(evErrorMessage(xhr));
                }
            },
            complete: function() {
                btn.prop('disabled', false);
            }
        });
    }

    $('#addEventForm').on('submit', function(e) {
        e.preventDefault();
        evSubmit($(this), '#addEventModal');
    });
    $('#editEventForm').on('submit', function(e) {
        e.preventDefault();
        evSubmit($(this), '#editEventModal');
    });

    // Edit modal bharo (JSON ya calendar event data) aur kholo
    function fillEditEvent(data) {
        $('#edit_ev_year').val(data.academic_year_id);
        $('#edit_ev_title').val(data.title);
        $('#edit_ev_start').val(data.start_date);
        $('#edit_ev_end').val(data.end_date);
        $('#edit_ev_description').val(data.description || '');
        $('#editEventModal input[name="event_type_id"]').each(function() {
            $(this).prop('checked', $(this).val() == data.event_type_id);
        });
        $('#editEventForm').attr('action', "{{ url('academic-calendar/update') }}/" + data.id);
        $('#editEventModal').modal('show');
    }
</script>
