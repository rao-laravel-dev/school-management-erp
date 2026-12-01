{{-- Dashboard shortcuts: welcome box (top of the admin, teacher, accountant, receptionist, librarian dashboards).
     Chips = Site Settings > Dashboard shortcuts selection, filtered by the viewer's own permission (DashboardShortcutsService); no chip left = box hidden. --}}
@php $dashboardShortcutsWelcomeChips = app(\App\Services\DashboardShortcutsService::class)->chipsFor(auth()->user()); @endphp
{{-- old: whole box hidden when no chip was left; now greeting + date pill always show, only the chips grid is hidden --}}
<div class="dashboard-shortcuts-welcome mb-4">
    <div class="dashboard-shortcuts-welcome-left">
        <span class="dashboard-shortcuts-welcome-pill"><i class="bx bx-time-five"></i> <span id="dashboard-shortcuts-welcome-datetime">&nbsp;</span></span>
        <h3 class="dashboard-shortcuts-welcome-title"><span id="dashboard-shortcuts-welcome-greeting">Hello</span>, {{ Auth::user()->name }}</h3>
        <p class="dashboard-shortcuts-welcome-sub mb-0">Here is what's happening in your school today.</p>
    </div>
    @if(count($dashboardShortcutsWelcomeChips))
    <div class="dashboard-shortcuts-welcome-chips">
        @foreach($dashboardShortcutsWelcomeChips as $chip)
            {{-- old: link only with the page's own permission, otherwise a plain text chip (now chips without permission are not listed at all) --}}
            <a class="dashboard-shortcuts-welcome-chip dashboard-shortcuts-welcome-chip-link" href="{{ $chip['url'] }}">
                <span class="dashboard-shortcuts-welcome-chip-icon"><i class="{{ $chip['icon'] }}"></i></span>
                <span class="dashboard-shortcuts-welcome-chip-text">
                    <span class="dashboard-shortcuts-welcome-chip-label">{{ $chip['label'] }}</span>
                    <span class="dashboard-shortcuts-welcome-chip-value">{{ $chip['value'] }}</span>
                </span>
            </a>
        @endforeach
    </div>
    @endif
</div>

@push('styles')
<style>
    /* Colours come from the Site Settings theme (--ss-primary / --ss-accent / --ss-primary-rgb / --ss-primary-text, set in partials/site_theme) */
    .dashboard-shortcuts-welcome { display: flex; align-items: center; justify-content: space-between; gap: 24px; padding: 24px 28px; border-radius: 16px;
        background: linear-gradient(135deg, rgba(var(--ss-primary-rgb), .16) 0%, rgba(var(--ss-primary-rgb), .08) 45%, color-mix(in srgb, var(--ss-accent) 18%, transparent) 100%);
        border: 1px solid rgba(var(--ss-primary-rgb), .25); }
    html.dark-theme .dashboard-shortcuts-welcome { background: linear-gradient(135deg, rgba(var(--ss-primary-rgb), .34) 0%, rgba(var(--ss-primary-rgb), .16) 45%, color-mix(in srgb, var(--ss-accent) 30%, transparent) 100%); border-color: rgba(var(--ss-primary-rgb), .4); }
    .dashboard-shortcuts-welcome-left { flex: 1 1 320px; min-width: 0; }
    .dashboard-shortcuts-welcome-pill { display: inline-flex; align-items: center; gap: 6px; padding: 5px 14px; border-radius: 50px; font-size: 13px; font-weight: 500;
        background: rgba(var(--ss-primary-rgb), .16); color: var(--ss-primary-text); }
    html.dark-theme .dashboard-shortcuts-welcome-pill { background: rgba(var(--ss-primary-rgb), .28); }
    .dashboard-shortcuts-welcome-title { margin: 14px 0 6px; font-weight: 700; }
    .dashboard-shortcuts-welcome-sub { color: #6c757d; }
    html.dark-theme .dashboard-shortcuts-welcome-sub { color: #aab0b6; }
    .dashboard-shortcuts-welcome-chips { flex: 1 1 420px; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
    .dashboard-shortcuts-welcome-chip { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 12px; min-width: 0; color: inherit; text-decoration: none;
        background: rgba(255, 255, 255, .55); border: 1px solid rgba(var(--ss-primary-rgb), .2); }
    html.dark-theme .dashboard-shortcuts-welcome-chip { background: rgba(255, 255, 255, .06); border-color: rgba(255, 255, 255, .12); }
    .dashboard-shortcuts-welcome-chip-link { cursor: pointer; transition: box-shadow .15s, transform .15s, border-color .15s; }
    .dashboard-shortcuts-welcome-chip-link:hover, .dashboard-shortcuts-welcome-chip-link:focus-visible { color: inherit; border-color: var(--ss-primary); box-shadow: 0 4px 14px rgba(var(--ss-primary-rgb), .25); transform: translateY(-1px); outline: none; }
    .dashboard-shortcuts-welcome-chip-icon { flex: 0 0 34px; height: 34px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
        font-size: 18px; background: rgba(var(--ss-primary-rgb), .18); color: var(--ss-primary-text); }
    .dashboard-shortcuts-welcome-chip-text { display: flex; flex-direction: column; min-width: 0; }
    .dashboard-shortcuts-welcome-chip-label { font-size: 10px; letter-spacing: .5px; text-transform: uppercase; color: #6c757d; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    html.dark-theme .dashboard-shortcuts-welcome-chip-label { color: #aab0b6; }
    .dashboard-shortcuts-welcome-chip-value { font-size: 15px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    @media (max-width: 991.98px) {
        .dashboard-shortcuts-welcome { flex-direction: column; align-items: stretch; padding: 18px; gap: 18px; }
        .dashboard-shortcuts-welcome-chips { flex-basis: auto; }
    }
    @media (max-width: 575.98px) {
        .dashboard-shortcuts-welcome-chips { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
</style>
@endpush

@push('scripts')
<script>
    // Welcome box: live date-time + greeting by hour (no ?? / ?.)
    function dashboardShortcutsWelcomeTick() {
        var now = new Date();
        // Hour in app timezone (Asia/Karachi), not the browser timezone
        var h = parseInt(now.toLocaleString('en-GB', { hour: '2-digit', hour12: false, timeZone: 'Asia/Karachi' }), 10) % 24;
        // 05-11 morning, 12-16 afternoon, 17-20 evening, 21-04 night
        var greeting = h >= 5 && h < 12 ? 'Good morning' : (h >= 12 && h < 17 ? 'Good afternoon' : (h >= 17 && h < 21 ? 'Good evening' : 'Good night'));
        var dateText = now.toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', timeZone: 'Asia/Karachi' });
        var timeText = now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', second: '2-digit', timeZone: 'Asia/Karachi' });
        var dt = document.getElementById('dashboard-shortcuts-welcome-datetime');
        var gr = document.getElementById('dashboard-shortcuts-welcome-greeting');
        if (dt) { dt.textContent = dateText + ' · ' + timeText; }
        if (gr) { gr.textContent = greeting; }
    }
    dashboardShortcutsWelcomeTick();
    setInterval(dashboardShortcutsWelcomeTick, 1000);
</script>
@endpush
