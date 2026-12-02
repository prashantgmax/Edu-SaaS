{{-- Shared <head> for public, member and admin layouts. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
@if ($noindex ?? false)
    <meta name="robots" content="noindex, nofollow">
@endif
<title>{{ filled($title ?? null) ? $title.' | ' : '' }}{{ \App\Support\Organization::name() }}</title>
@vite(['resources/css/app.css', 'resources/js/app.js'])
