{{-- Dashboard shortcuts tab: carousel items (grouped by main menu, read from the sidebar partial) + welcome chips. Needs $dashboardShortcutsMenu, $dashboardShortcutsSelected --}}
@php
    $dashboardShortcutsCanManage = auth()->user()->can('manage-site-settings');
    $dashboardShortcutsChipList = \App\Services\DashboardShortcutsService::CHIPS;
@endphp

<form method="POST" action="{{ route('site_setting.dashboard_shortcuts.update') }}" id="dashboard-shortcuts-form">
    @csrf

    <div class="card mb-2">
        <div class="card-header py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0">Carousel items</h5>
            <small class="text-muted ds-small">Shown on the admin, teacher, accountant, receptionist and librarian dashboards. Each user only sees the items their own permissions allow.</small>
        </div>
        <div class="card-body p-2">
            @foreach($dashboardShortcutsMenu as $group)
            <div class="dashboard-shortcuts-group border rounded p-2 mb-2">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0 ds-small fw-semibold"><i class="{{ $group['icon'] }}"></i> {{ $group['title'] }}</h6>
                    @if($dashboardShortcutsCanManage)
                    <div class="form-check form-switch ds-switch mb-0">
                        <input class="form-check-input dashboard-shortcuts-group-all" type="checkbox" id="dashboard-shortcuts-all-{{ $loop->index }}">
                        <label class="form-check-label ds-small text-muted" for="dashboard-shortcuts-all-{{ $loop->index }}">Select all</label>
                    </div>
                    @endif
                </div>
                <div class="row g-2">
                    @foreach($group['items'] as $item)
                    <div class="col-md-4 col-sm-6">
                        <div class="form-check form-switch ds-switch">
                            <input class="form-check-input dashboard-shortcuts-carousel-item" type="checkbox" name="carousel[]" value="{{ $item['key'] }}"
                                   id="dashboard-shortcuts-item-{{ $loop->parent->index }}-{{ $loop->index }}"
                                   {{ in_array($item['key'], $dashboardShortcutsSelected['carousel'], true) ? 'checked' : '' }}
                                   {{ $dashboardShortcutsCanManage ? '' : 'disabled' }}>
                            <label class="form-check-label" for="dashboard-shortcuts-item-{{ $loop->parent->index }}-{{ $loop->index }}">
                                {{ $item['label'] }}
                                <small class="text-muted d-block">{{ implode(', ', $item['perms']) }}</small>
                            </label>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endforeach
        </div>
    </div>

    <div class="card mb-2">
        <div class="card-header py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0">Welcome chips</h5>
            <small class="text-muted ds-small">Stat boxes in the welcome banner. A chip shows only to users with its permission.</small>
        </div>
        <div class="card-body p-2">
            <div class="row g-2">
                @foreach($dashboardShortcutsChipList as $chipKey => $chip)
                <div class="col-md-4 col-sm-6">
                    <div class="form-check form-switch ds-switch">
                        <input class="form-check-input" type="checkbox" name="chips[]" value="{{ $chipKey }}" id="dashboard-shortcuts-chip-{{ $chipKey }}"
                               {{ in_array($chipKey, $dashboardShortcutsSelected['chips'], true) ? 'checked' : '' }}
                               {{ $dashboardShortcutsCanManage ? '' : 'disabled' }}>
                        <label class="form-check-label" for="dashboard-shortcuts-chip-{{ $chipKey }}">
                            <i class="{{ $chip['icon'] }}"></i> {{ $chip['label'] }}
                            <small class="text-muted d-block">{{ $chip['can'] }}</small>
                        </label>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>

    @can('manage-site-settings')
    <div class="d-flex gap-2 mb-3">
        <button type="submit" class="btn btn-primary btn-sm">Save</button>
        <button type="submit" class="btn btn-outline-secondary btn-sm" formaction="{{ route('site_setting.dashboard_shortcuts.reset') }}" formnovalidate>Reset to default</button>
    </div>
    @endcan
</form>

@push('scripts')
<script>
    // Dashboard shortcuts: "Select all" per menu group (kept in sync with its items; no ?? / ?.)
    (function () {
        function dashboardShortcutsSyncGroup(group) {
            var all = group.querySelector('.dashboard-shortcuts-group-all');
            if (!all) { return; }
            var items = group.querySelectorAll('.dashboard-shortcuts-carousel-item');
            var checked = group.querySelectorAll('.dashboard-shortcuts-carousel-item:checked');
            all.checked = items.length > 0 && items.length === checked.length;
        }
        document.querySelectorAll('.dashboard-shortcuts-group').forEach(function (group) {
            dashboardShortcutsSyncGroup(group);
            var all = group.querySelector('.dashboard-shortcuts-group-all');
            if (all) {
                all.addEventListener('change', function () {
                    group.querySelectorAll('.dashboard-shortcuts-carousel-item').forEach(function (cb) { cb.checked = all.checked; });
                });
            }
            group.querySelectorAll('.dashboard-shortcuts-carousel-item').forEach(function (cb) {
                cb.addEventListener('change', function () { dashboardShortcutsSyncGroup(group); });
            });
        });
    })();
</script>
@endpush

@push('styles')
<style>
    /* Dashboard shortcuts tab: compact sizing; label click toggles its switch (label for= id) */
    #dashboard-shortcuts-form .ds-small { font-size: .78rem; }
    #dashboard-shortcuts-form .ds-switch .form-check-label { font-size: .8rem; line-height: 1.25; cursor: pointer; }
    #dashboard-shortcuts-form .ds-switch .form-check-label small { font-size: .7rem; }
    #dashboard-shortcuts-form .ds-switch .form-check-input { cursor: pointer; }
    #dashboard-shortcuts-form .ds-switch .form-check-input:disabled,
    #dashboard-shortcuts-form .ds-switch .form-check-input:disabled ~ .form-check-label { cursor: not-allowed; }
</style>
@endpush
