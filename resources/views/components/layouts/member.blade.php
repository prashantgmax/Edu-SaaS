{{--
    Member area layout: the dashboard and the SRS §6 items (App\Support\MemberMenu).
--}}
@props(['title' => null])

@php
    $unread = auth('web')->user()?->unreadNotifications()->count() ?? 0;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title, 'noindex' => true])
</head>
<body class="bg-body-tertiary">
    <a class="visually-hidden-focusable position-absolute top-0 start-0 p-2 bg-white" href="#main">{{ __('common.skip_to_content') }}</a>

    <nav class="navbar bg-white border-bottom shadow-sm sticky-top" aria-label="{{ __('common.member_area') }}">
        <div class="container-fluid">
            <button class="btn btn-outline-secondary d-lg-none" type="button" data-bs-toggle="offcanvas"
                    data-bs-target="#memberSidebar" aria-controls="memberSidebar" aria-label="{{ __('common.toggle_navigation') }}">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>
            <span class="navbar-brand mb-0 h1 fs-6 fw-semibold">
                {{ \App\Support\Organization::name() }} · {{ __('common.member_area') }}
            </span>
            <div class="d-flex align-items-center gap-2">
                <x-locale-switcher />
                @if (Route::has('logout'))
                    <form method="POST" action="{{ route('logout') }}">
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
        <aside class="offcanvas-lg offcanvas-start eams-sidebar bg-white border-end" tabindex="-1" id="memberSidebar"
               aria-labelledby="memberSidebarLabel">
            <div class="offcanvas-header">
                <h2 class="offcanvas-title fs-6" id="memberSidebarLabel">{{ __('common.menu') }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#memberSidebar"
                        aria-label="{{ __('common.close') }}"></button>
            </div>
            <div class="offcanvas-body p-3">
                <ul class="nav nav-pills flex-column gap-1 w-100">
                    <li class="nav-item">
                        <a @class(['nav-link', 'active' => request()->routeIs('member.dashboard')]) href="{{ route('member.dashboard') }}">
                            <i class="bi bi-speedometer2 me-2" aria-hidden="true"></i>{{ __('common.dashboard') }}
                        </a>
                    </li>
                    @foreach (\App\Support\MemberMenu::items() as $item)
                        <li class="nav-item">
                            <a @class(['nav-link', 'active' => request()->routeIs($item['active'])]) href="{{ route($item['route']) }}">
                                <i class="bi bi-{{ $item['icon'] }} me-2" aria-hidden="true"></i>{{ $item['label'] }}
                                @if ($item['key'] === 'notifications' && $unread > 0)
                                    <span class="badge text-bg-danger">{{ $unread }}<span class="visually-hidden"> {{ __('member.unread', ['count' => $unread]) }}</span></span>
                                @endif
                            </a>
                        </li>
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
