{{-- Minimal layout for admin sign-in pages (no navigation, not indexed). --}}
@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title, 'noindex' => true])
</head>
<body class="bg-dark-subtle d-flex flex-column min-vh-100">
    <a class="visually-hidden-focusable position-absolute top-0 start-0 p-2 bg-white" href="#main">{{ __('common.skip_to_content') }}</a>

    <header class="py-3">
        <div class="container d-flex justify-content-between align-items-center">
            <span class="fw-semibold">{{ \App\Support\Organization::shortName() }} · {{ __('common.admin_panel') }}</span>
            <x-locale-switcher />
        </div>
    </header>

    <main id="main" class="flex-grow-1 d-flex align-items-start justify-content-center py-4" tabindex="-1">
        <div class="w-100" style="max-width: 26rem;">
            <x-flash />
            {{ $slot }}
        </div>
    </main>
</body>
</html>
