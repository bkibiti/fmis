{{--
    Permission picker for "New role" / "Edit role": permissions grouped by area, each group with
    its own "select all". Needs $permissions (all permissions) and $selectedPermissions (int ids).
--}}
@php
    $groupFor = function (string $name): string {
        $n = strtolower($name);

        return match (true) {
            str_contains($n, 'expense') || str_contains($n, 'income') => 'expenses',
            str_contains($n, 'type') || str_contains($n, 'method') || str_contains($n, 'setting') || str_contains($n, 'master') => 'setup',
            str_contains($n, 'user') || str_contains($n, 'role') => 'users',
            str_contains($n, 'share') => 'shares',
            str_contains($n, 'loan') || str_contains($n, 'guarant') || str_contains($n, 'disburse') || str_contains($n, 'repayment') => 'loans',
            str_contains($n, 'member') => 'members',
            str_contains($n, 'contribution') || str_contains($n, 'payment') || str_contains($n, 'fine') || str_contains($n, 'penalt') => 'contributions',
            str_contains($n, 'report') => 'reports',
            str_contains($n, 'reminder') => 'reminders',
            str_contains($n, 'dashboard') => 'dashboard',
            default => 'other',
        };
    };

    $groupInfo = [
        'dashboard' => ['Dashboard', 'bi-speedometer2'],
        'members' => ['Members', 'bi-people'],
        'contributions' => ['Contributions & payments', 'bi-cash-stack'],
        'shares' => ['Shares', 'bi-pie-chart'],
        'loans' => ['Loans', 'bi-cash-coin'],
        'expenses' => ['Expenses & income', 'bi-wallet2'],
        'reports' => ['Reports', 'bi-file-earmark-bar-graph'],
        'reminders' => ['Reminders', 'bi-alarm'],
        'setup' => ['Setup: types, methods & settings', 'bi-sliders'],
        'users' => ['Users & roles', 'bi-person-gear'],
        'other' => ['Other', 'bi-three-dots'],
    ];

    // "View …" first in each group, then the rest A–Z.
    $grouped = collect($permissions)
        ->groupBy(fn ($p) => $groupFor($p->name))
        ->map(fn ($items) => $items->sortBy(fn ($p) => (str_starts_with($p->name, 'View') ? '0' : '1').strtolower($p->name))->values());
    $ordered = collect(array_keys($groupInfo))->filter(fn ($key) => $grouped->has($key));
@endphp

<div class="rp-perms">
    <div class="rp-perms__bar">
        <div class="form-check form-switch m-0">
            <input class="form-check-input" type="checkbox" id="check_all">
            <label for="check_all" class="form-check-label fw-semibold">{{ __('Select all permissions') }}</label>
        </div>
        <span class="text-body-secondary small" id="perm_total"></span>
    </div>

    <div class="rp-perms__grid">
        @foreach ($ordered as $key)
            @php [$title, $icon] = $groupInfo[$key]; @endphp
            <section class="rp-group" data-group="{{ $key }}">
                <header class="rp-group__head">
                    <span class="rp-group__icon"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
                    <span class="rp-group__title">{{ __($title) }}</span>
                    <span class="rp-group__count js-group-count"></span>
                    <div class="form-check form-switch m-0 ms-auto" title="{{ __('Select all in this group') }}">
                        <input class="form-check-input js-group-all" type="checkbox" id="group_all_{{ $key }}" aria-label="{{ __('Select all in :group', ['group' => __($title)]) }}">
                    </div>
                </header>
                <div class="rp-group__items">
                    @foreach ($grouped[$key] as $permission)
                        <label class="rp-perm" for="perm_{{ $permission->id }}">
                            <input class="form-check-input perm-checkbox" type="checkbox" name="permissions[]" id="perm_{{ $permission->id }}"
                                value="{{ $permission->id }}" @checked(in_array((int) $permission->id, $selectedPermissions, true))>
                            <span>{{ $permission->name }}</span>
                        </label>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</div>

@once
    @push('page_scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const checkAll = document.getElementById('check_all');
                const all = Array.from(document.querySelectorAll('.perm-checkbox'));
                const total = document.getElementById('perm_total');
                const groups = Array.from(document.querySelectorAll('.rp-group'));

                function setState(box, checked, count) {
                    box.checked = checked === count && count > 0;
                    box.indeterminate = checked > 0 && checked < count;
                }

                function sync() {
                    groups.forEach(function (group) {
                        const boxes = Array.from(group.querySelectorAll('.perm-checkbox'));
                        const checked = boxes.filter(function (b) { return b.checked; }).length;
                        setState(group.querySelector('.js-group-all'), checked, boxes.length);
                        group.querySelector('.js-group-count').textContent = checked + ' / ' + boxes.length;
                        group.classList.toggle('is-on', checked > 0);
                    });
                    const checked = all.filter(function (b) { return b.checked; }).length;
                    setState(checkAll, checked, all.length);
                    total.textContent = checked + ' / ' + all.length;
                }

                checkAll.addEventListener('change', function () {
                    all.forEach(function (b) { b.checked = checkAll.checked; });
                    sync();
                });

                groups.forEach(function (group) {
                    group.querySelector('.js-group-all').addEventListener('change', function (event) {
                        group.querySelectorAll('.perm-checkbox').forEach(function (b) { b.checked = event.target.checked; });
                        sync();
                    });
                });

                all.forEach(function (b) { b.addEventListener('change', sync); });
                sync();
            });
        </script>
    @endpush
@endonce
