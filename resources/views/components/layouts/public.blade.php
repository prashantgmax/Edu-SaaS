{{-- Public website layout (SRS §15). Pages are added in Phase 21. --}}
@props(['title' => null, 'noindex' => false])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title, 'noindex' => $noindex])
</head>
<body class="d-flex flex-column min-vh-100 bg-body-tertiary">
    <a class="visually-hidden-focusable position-absolute top-0 start-0 p-2 bg-white" href="#main">{{ __('common.skip_to_content') }}</a>

    <header>
        <nav class="navbar navbar-expand-xl bg-white border-bottom shadow-sm" aria-label="{{ __('common.menu') }}">
            <div class="container">
                <a class="navbar-brand fw-semibold" href="{{ route('home') }}">
                    {{ \App\Support\Organization::name() }}
                </a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNav"
                        aria-controls="publicNav" aria-expanded="false" aria-label="{{ __('common.toggle_navigation') }}">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="publicNav">
                    <ul class="navbar-nav me-auto mb-2 mb-xl-0">
                        <li class="nav-item">
                            <a @class(['nav-link text-nowrap', 'active' => request()->routeIs('home')]) href="{{ route('home') }}"
                               @if (request()->routeIs('home')) aria-current="page" @endif>{{ __('common.home') }}</a>
                        </li>
                        @foreach (['elections.index' => 'elections.public.title', 'candidates.index' => 'candidates.public.title', 'elections.schedule' => 'elections.public.schedule', 'results.index' => 'election_results.public.title'] as $route => $label)
                            <li class="nav-item">
                                <a @class(['nav-link text-nowrap', 'active' => request()->routeIs($route)]) href="{{ route($route) }}"
                                   @if (request()->routeIs($route)) aria-current="page" @endif>{{ __($label) }}</a>
                            </li>
                        @endforeach
                    </ul>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        @auth('web')
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('member.dashboard') }}">{{ __('common.member_area') }}</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('common.logout') }}</button>
                            </form>
                        @else
                            @if (Route::has('register'))
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('register') }}">{{ __('common.register') }}</a>
                            @endif
                            @if (Route::has('login'))
                                <a class="btn btn-sm btn-primary" href="{{ route('login') }}">{{ __('common.login') }}</a>
                            @endif
                        @endauth
                        <x-locale-switcher />
                    </div>
                </div>
            </div>
        </nav>
    </header>

    <main id="main" class="flex-grow-1 py-4" tabindex="-1">
        <div class="container">
            <x-flash />
            {{ $slot }}
        </div>
    </main>

    <footer class="border-top bg-white py-3 mt-auto">
        <div class="container small text-secondary d-flex flex-wrap justify-content-between gap-2">
            <span>&copy; {{ now()->year }} {{ \App\Support\Organization::name() }}. {{ __('common.all_rights_reserved') }}</span>
            <span>{{ __('common.national_level') }}</span>
        </div>
    </footer>
</body>
</html>
