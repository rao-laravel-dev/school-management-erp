{{-- Dashboard shortcuts: carousel (under the welcome box on the admin, teacher, accountant, receptionist, librarian dashboards).
     Items = Site Settings > Dashboard shortcuts selection, each filtered by the viewer's own permission (DashboardShortcutsService); no item left = row hidden. --}}
@php $dashboardShortcutsCarouselItems = app(\App\Services\DashboardShortcutsService::class)->carouselFor(auth()->user()); @endphp
@if(count($dashboardShortcutsCarouselItems))
<div class="dashboard-shortcuts-carousel mb-4">
    <button type="button" class="dashboard-shortcuts-carousel-arrow dashboard-shortcuts-carousel-prev" id="dashboard-shortcuts-carousel-prev" aria-label="Scroll left"><i class="bx bx-chevron-left"></i></button>
    <div class="dashboard-shortcuts-carousel-track" id="dashboard-shortcuts-carousel-track">
        {{-- Marquee loop: the list is rendered twice, the 2nd set is a hidden copy (aria-hidden, links not focusable) --}}
        @foreach([false, true] as $dashboardShortcutsCarouselClone)
            @foreach($dashboardShortcutsCarouselItems as $item)
                <a href="{{ $item['url'] }}" class="dashboard-shortcuts-carousel-item {{ $dashboardShortcutsCarouselClone ? 'dashboard-shortcuts-carousel-clone' : '' }}" @if($dashboardShortcutsCarouselClone) aria-hidden="true" tabindex="-1" @endif>
                    <span class="dashboard-shortcuts-carousel-icon bg-light-{{ $item['color'] }} text-{{ $item['color'] }}"><i class="{{ $item['icon'] }}"></i></span>
                    <span class="dashboard-shortcuts-carousel-label">{{ $item['label'] }}</span>
                </a>
            @endforeach
        @endforeach
    </div>
    <button type="button" class="dashboard-shortcuts-carousel-arrow dashboard-shortcuts-carousel-next" id="dashboard-shortcuts-carousel-next" aria-label="Scroll right"><i class="bx bx-chevron-right"></i></button>
</div>

@push('styles')
<style>
    .dashboard-shortcuts-carousel { position: relative; }
    .dashboard-shortcuts-carousel-track { display: flex; gap: 12px; overflow-x: auto; -webkit-overflow-scrolling: touch;
        scrollbar-width: none; -ms-overflow-style: none; padding: 4px 2px; }
    .dashboard-shortcuts-carousel-track::-webkit-scrollbar { display: none; }
    .dashboard-shortcuts-carousel-item { flex: 0 0 auto; display: inline-flex; align-items: center; gap: 10px; padding: 8px 18px 8px 8px; border-radius: 50px;
        background: var(--bs-body-bg, #fff); border: 1px solid rgba(0, 0, 0, .10); color: inherit; text-decoration: none; white-space: nowrap;
        font-weight: 500; transition: box-shadow .15s, transform .15s; }
    html.dark-theme .dashboard-shortcuts-carousel-item { background: rgba(255, 255, 255, .05); border-color: rgba(255, 255, 255, .14); }
    .dashboard-shortcuts-carousel-item { position: relative; z-index: 1; cursor: pointer; pointer-events: auto; -webkit-user-drag: none; user-select: none; }
    .dashboard-shortcuts-carousel-item:hover, .dashboard-shortcuts-carousel-item:focus-visible { color: inherit; border-color: var(--ss-primary); background: rgba(var(--ss-primary-rgb), .08);
        box-shadow: 0 4px 14px rgba(var(--ss-primary-rgb), .25); transform: translateY(-1px); outline: none; }
    .dashboard-shortcuts-carousel-icon { width: 32px; height: 32px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 18px; }
    .dashboard-shortcuts-carousel-arrow { position: absolute; top: 50%; transform: translateY(-50%); z-index: 2; width: 32px; height: 32px; border-radius: 50%;
        display: none; align-items: center; justify-content: center; font-size: 20px; padding: 0; cursor: pointer;
        background: var(--bs-body-bg, #fff); color: inherit; border: 1px solid rgba(0, 0, 0, .15); box-shadow: 0 2px 8px rgba(0, 0, 0, .15); }
    html.dark-theme .dashboard-shortcuts-carousel-arrow { background: #2a3033; border-color: rgba(255, 255, 255, .2); }
    .dashboard-shortcuts-carousel-prev { left: -6px; }
    .dashboard-shortcuts-carousel-next { right: -6px; }
    .dashboard-shortcuts-carousel-arrow.dashboard-shortcuts-carousel-show { display: inline-flex; }
    .dashboard-shortcuts-carousel-clone-off .dashboard-shortcuts-carousel-clone { display: none; }
</style>
@endpush

@push('scripts')
<script>
    // Feature carousel: continuous right-to-left marquee (~40px/s, seamless loop over 2 copies of the list); arrows move one pill and wrap (no ?? / ?.)
    (function () {
        var track = document.getElementById('dashboard-shortcuts-carousel-track');
        var prev = document.getElementById('dashboard-shortcuts-carousel-prev');
        var next = document.getElementById('dashboard-shortcuts-carousel-next');
        if (!track || !prev || !next) { return; }
        var box = track.parentNode;

        var SPEED = 40;               // px per second
        var GAP = 12;                 // same as the CSS gap
        var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var pos = 0;                  // float scroll position (browsers round scrollLeft)
        var setWidth = 0;             // width of the first set
        var loopOn = false;
        var paused = false;
        var animActive = false;       // arrow animation running (own JS, same float pos as the loop)
        var animTarget = 0;           // arrow animation target (extended by every click)
        var lastTime = null;
        var resumeTimer = null;

        function dashboardShortcutsCarouselMeasure() {
            var first = track.querySelector('.dashboard-shortcuts-carousel-item');
            var clone = track.querySelector('.dashboard-shortcuts-carousel-clone');
            setWidth = (first && clone) ? clone.offsetLeft - first.offsetLeft : 0;
            // everything fits: no motion, hide the copy and the arrows
            track.parentNode.classList.remove('dashboard-shortcuts-carousel-clone-off');
            loopOn = setWidth > 0 && (setWidth - GAP) > track.clientWidth;
            if (!loopOn) {
                box.classList.add('dashboard-shortcuts-carousel-clone-off');
                track.scrollLeft = 0;
                pos = 0;
            }
            prev.classList.toggle('dashboard-shortcuts-carousel-show', loopOn);
            next.classList.toggle('dashboard-shortcuts-carousel-show', loopOn);
        }
        function dashboardShortcutsCarouselWrap() {
            if (setWidth <= 0) { return; }
            while (pos >= setWidth) { pos -= setWidth; }
            while (pos < 0) { pos += setWidth; }
        }
        function dashboardShortcutsCarouselFrame(t) {
            requestAnimationFrame(dashboardShortcutsCarouselFrame);
            var dt = lastTime === null ? 0 : Math.min(t - lastTime, 100);
            lastTime = t;
            if (!loopOn || document.hidden) { return; }
            if (animActive) {
                // ease-out (~300ms): close a fixed share of the remaining distance each frame; wrap pos + target together
                pos += (animTarget - pos) * (1 - Math.exp(-dt / 70));
                if (Math.abs(animTarget - pos) < 0.5) { pos = animTarget; animActive = false; }
                if (pos >= setWidth) { pos -= setWidth; animTarget -= setWidth; }
                if (pos < 0) { pos += setWidth; animTarget += setWidth; }
                track.scrollLeft = pos;
                return;
            }
            if (paused || reduceMotion) { return; }
            pos += SPEED * dt / 1000;
            dashboardShortcutsCarouselWrap();
            track.scrollLeft = pos;
        }

        // One pill (width + gap) either way, wraps around; every click extends the target, so rapid clicks each move one more pill
        function dashboardShortcutsCarouselArrow(dir) {
            if (!loopOn) { return; }
            var first = track.querySelector('.dashboard-shortcuts-carousel-item');
            var step = first ? first.offsetWidth + GAP : 160;
            if (!animActive) {
                if (paused) { pos = track.scrollLeft; }   // manual swipe / wheel moved the row
                animTarget = pos;
            }
            animTarget += dir * step;
            animActive = true;
        }
        prev.addEventListener('click', function () { dashboardShortcutsCarouselArrow(-1); });
        next.addEventListener('click', function () { dashboardShortcutsCarouselArrow(1); });

        // Pause: hover, keyboard focus, touch (resume 2.5 s after touch end), hidden tab (frame loop checks document.hidden)
        function dashboardShortcutsCarouselPause() { paused = true; clearTimeout(resumeTimer); }
        function dashboardShortcutsCarouselResume() { clearTimeout(resumeTimer); if (!animActive) { pos = track.scrollLeft; } paused = false; }
        // pills only (track), the arrow buttons are outside it and do not pause the row
        track.addEventListener('mouseenter', dashboardShortcutsCarouselPause);
        track.addEventListener('mouseleave', dashboardShortcutsCarouselResume);
        track.addEventListener('focusin', dashboardShortcutsCarouselPause);
        track.addEventListener('focusout', dashboardShortcutsCarouselResume);
        track.addEventListener('touchstart', dashboardShortcutsCarouselPause, { passive: true });
        track.addEventListener('touchend', function () { clearTimeout(resumeTimer); resumeTimer = setTimeout(dashboardShortcutsCarouselResume, 2500); }, { passive: true });
        // manual swipe / wheel keeps the loop seamless
        track.addEventListener('scroll', function () {
            if (!loopOn || !paused) { return; }
            if (track.scrollLeft >= setWidth) { track.scrollLeft -= setWidth; }
        });
        window.addEventListener('resize', dashboardShortcutsCarouselMeasure);
        dashboardShortcutsCarouselMeasure();
        requestAnimationFrame(dashboardShortcutsCarouselFrame);
    })();
</script>
@endpush
@endif
