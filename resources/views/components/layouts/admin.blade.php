{{--
    Admin panel layout (SRS §14). Web-only; MFA enforced (Phase 3).
    Each menu item is shown only if the signed-in administrator passes its
    ability check (permission + policy, docs/RBAC.md). Hiding a link is a
    convenience; every route enforces the same check.
--}}
@props(['title' => null])

@php
    $adminMenu = [
        ['route' => 'admin.dashboard', 'icon' => 'speedometer2', 'label' => __('admin.menu.dashboard'), 'can' => null],
        ['route' => 'admin.verification.index', 'icon' => 'person-check', 'label' => __('admin.menu.verification'), 'can' => ['viewQueue', \App\Models\Member::class]],
        ['route' => 'admin.members.index', 'icon' => 'person-lines-fill', 'label' => __('admin.menu.members'), 'can' => ['viewAny', \App\Models\Member::class]],
        ['route' => 'admin.elections.index', 'icon' => 'check2-square', 'label' => __('admin.menu.elections'), 'can' => ['viewAny', \App\Models\Election::class]],
        ['route' => 'admin.nominations.index', 'icon' => 'file-earmark-person', 'label' => __('admin.menu.nominations'), 'can' => ['viewAny', \App\Models\Nomination::class]],
        ['route' => 'admin.approvals.index', 'icon' => 'people-fill', 'label' => __('admin.menu.approvals'), 'can' => ['viewAny', \App\Models\ApprovalRequest::class]],
        ['route' => 'admin.payments.index', 'icon' => 'cash-coin', 'label' => __('payments.menu.admin'), 'can' => ['payments.view']],
        ['route' => 'admin.plans.index', 'icon' => 'card-checklist', 'label' => __('admin.menu.plans'), 'can' => ['plans.manage']],
        ['route' => 'admin.masters.index', 'icon' => 'list-ul', 'label' => __('admin.menu.masters'), 'can' => ['masters.manage']],
        ['route' => 'admin.locations.index', 'icon' => 'geo-alt', 'label' => __('admin.menu.locations'), 'can' => ['locations.manage']],
        ['route' => 'admin.users.index', 'icon' => 'people', 'label' => __('admin.menu.users'), 'can' => ['admins.manage']],
        ['route' => 'admin.roles.index', 'icon' => 'shield-lock', 'label' => __('admin.menu.roles'), 'can' => ['roles.manage']],
        ['route' => 'admin.settings.index', 'icon' => 'gear', 'label' => __('admin.menu.settings'), 'can' => ['settings.manage']],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title, 'noindex' => true])
</head>
<body class="bg-body-tertiary">
    <a class="visually-hidden-focusable position-absolute top-0 start-0 p-2 bg-white" href="#main">{{ __('common.skip_to_content') }}</a>

    <nav class="navbar navbar-dark bg-dark sticky-top" aria-label="{{ __('common.admin_panel') }}">
        <div class="container-fluid">
            <button class="btn btn-outline-light d-lg-none" type="button" data-bs-toggle="offcanvas"
                    data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-label="{{ __('common.toggle_navigation') }}">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>
            <span class="navbar-brand mb-0 h1 fs-6 fw-semibold">
                {{ \App\Support\Organization::shortName() }} · {{ __('common.admin_panel') }}
            </span>
            <div class="d-flex align-items-center gap-2 bg-white rounded px-2 py-1">
                <x-locale-switcher />
                @if (Route::has('admin.logout'))
                    <form method="POST" action="{{ route('admin.logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-box-arrow-right" aria-hidden="true"></i> {{ __('common.logout') }}
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </nav>

    <div class="d-lg-flex">
        <aside class="offcanvas-lg offcanvas-start eams-sidebar bg-white border-end" tabindex="-1" id="adminSidebar"
               aria-labelledby="adminSidebarLabel">
            <div class="offcanvas-header">
                <h2 class="offcanvas-title fs-6" id="adminSidebarLabel">{{ __('common.menu') }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#adminSidebar"
                        aria-label="{{ __('common.close') }}"></button>
            </div>
            <div class="offcanvas-body p-3">
                <ul class="nav nav-pills flex-column gap-1 w-100">
                    @foreach ($adminMenu as $item)
                        @if (Route::has($item['route']) && ($item['can'] === null || Gate::check($item['can'][0], array_slice($item['can'], 1))))
                            <li class="nav-item">
                                <a @class(['nav-link', 'active' => request()->routeIs(str_ends_with($item['route'], '.index') ? \Illuminate\Support\Str::beforeLast($item['route'], '.').'.*' : $item['route'])]) href="{{ route($item['route']) }}">
                                    <i class="bi bi-{{ $item['icon'] }} me-2" aria-hidden="true"></i>{{ $item['label'] }}
                                </a>
                            </li>
                        @endif
                    @endforeach
                </ul>
            </div>
        </aside>

        <main id="main" class="flex-grow-1 p-3 p-lg-4" tabindex="-1">
            <x-flash />
            {{ $slot }}
        </main>
    </div>
</body>
</html>
