@extends($current_layout)

@push('styles')
<link rel="stylesheet" href="{{ asset('backend/assets/plugins/fullcalendar/css/main.min.css') }}">
<style>
    #calendar{
        width: 100%;
        background: #fff;
        padding: 15px;
    }
    #eventModal .invalid-feedback {
        font-size: 0.75rem;
        margin-top: 0.15rem;
    }
    #eventTypeWrapper.is-invalid-group .form-check {
        border-color: #dc3545 !important;
    }
</style>
@endpush

@section('content')
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Academic</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bx bx-home-alt"></i></a></li>
                <li class="breadcrumb-item active" aria-current="page">Calendar</li>
            </ol>
        </nav>
    </div>
    <div class="ms-auto d-flex gap-2">
        @can('manage-academics')
        <button type="button" class="btn btn-success btn-sm" id="addEventBtn" data-bs-toggle="modal" data-bs-target="#addEventModal">
            <i class="bx bx-plus"></i> Add Event
        </button>
        @endcan
        <a href="{{ route('academic_calendar.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bx bx-arrow-back"></i> Back to List
        </a>
    </div>
</div>

<div class="card radius-10">
    <div class="card-body">
        <div id="calendar"></div>
    </div>
</div>

{{-- Add/Edit Event modals (index page ke saath shared) --}}
@include('admin.academic_calendar.modals')
@endsection

@push('scripts')
<script src="{{ asset('backend/assets/plugins/fullcalendar/js/main.min.js') }}"></script>
@include('admin.academic_calendar.modal_js')
<script>
$(document).ready(function() {
    var canManage = @json($canManage);

    var calendarEl = document.getElementById('calendar');

    // Calendar ki height = viewport - calendar ka top - (footer + bottom padding ~70px), kam az kam 500px
    function calendarHeight() {
        var h = window.innerHeight - calendarEl.getBoundingClientRect().top - 70;
        return Math.max(h, 500);
    }

    // Height set karo, phir check karo ke month grid ke andar scroll to nahi; ho to utni height barha do (page scroll karega, grid nahi)
    function fitCalendar() {
        var h = calendarHeight();
        calendar.setOption('height', h);
        setTimeout(function() {
            var sc = calendarEl.querySelector('.fc-view-harness .fc-scroller');
            if (sc && sc.scrollHeight > sc.clientHeight) {
                calendar.setOption('height', h + (sc.scrollHeight - sc.clientHeight) + 2);
            }
        }, 60);
    }

    var calendar = new FullCalendar.Calendar(calendarEl, {
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek'
        },
        initialView: 'dayGridMonth',
        navLinks: true,
        selectable: canManage,
        nowIndicator: true,
        editable: false,
        dayMaxEvents: true,
        height: calendarHeight(), // viewport ke hisab se (neeche resize par dobara set)
        expandRows: true, // rows poori height bharein, month ke andar scroll nahi
        datesSet: function() { setTimeout(fitCalendar, 0); }, // naye month par bhi dobara fit
        events: @json($events),


        // Kisi bhi date pe click -> Add Event modal (sirf permission wale user ke liye)
        dateClick: function(info) {
            if (!canManage) return;
            $('#addEventForm')[0].reset();
            $('#add_ev_start').val(info.dateStr);
            $('#add_ev_end').val(info.dateStr);
            window.evKeepPrefill = true; // show.bs.modal reset dates ko na mitaye
            $('#addEventModal').modal('show');
        },

        // Kisi bhi event pe click -> Edit modal (sirf permission wale user ke liye)
        eventClick: function(info) {
            if (!canManage) {
                toastr.info(info.event.title + ' (' + info.event.startStr + ')');
                return;
            }

            var props = info.event.extendedProps;
            fillEditEvent({
                id: info.event.id,
                title: info.event.title,
                academic_year_id: props.academic_year_id,
                event_type_id: props.event_type_id,
                start_date: props.start_date,
                end_date: props.end_date,
                description: props.description
            });
        }
    });

    calendar.render();
    fitCalendar(); // pehli render ke baad measure

    // Pehli load par layout/fonts/CSS settle hone ke baad dobara fit (warna 6-week month mein inner scroll reh jata hai)
    requestAnimationFrame(function() { requestAnimationFrame(fitCalendar); });
    window.addEventListener('load', fitCalendar);
    if (document.fonts && document.fonts.ready) { document.fonts.ready.then(fitCalendar); }
    setTimeout(fitCalendar, 300);
    setTimeout(fitCalendar, 800);

    // Browser zoom / window resize par viewport badalta hai: height dobara nikalo
    window.addEventListener('resize', function() {
        fitCalendar();
    });
});
</script>
@endpush
