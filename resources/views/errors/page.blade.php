{{--
    Friendly error page. Deliberately standalone: no Vite assets, no database
    access, no exception details — so it still renders when something is broken.
--}}
@php
    $code = (int) ($code ?? 500);
    $key = in_array($code, [401, 403, 404, 405, 419, 429, 500, 503], true) ? $code : 500;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __("errors.http_{$key}.title") }} | {{ \App\Support\Organization::name() }}</title>
    <style>
        :root { color-scheme: light; }
        body {
            margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
            font-family: 'Noto Sans', 'Noto Sans Devanagari', 'Nirmala UI', 'Mangal', system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;
            background: #f8f9fa; color: #212529; line-height: 1.6; padding: 1rem;
        }
        .box { max-width: 32rem; text-align: center; background: #fff; border: 1px solid #dee2e6; border-radius: .5rem; padding: 2rem; }
        .code { font-size: .875rem; color: #6c757d; letter-spacing: .05em; margin: 0 0 .5rem; }
        h1 { font-size: 1.5rem; margin: 0 0 .75rem; }
        p { margin: 0 0 1.5rem; color: #495057; }
        a { display: inline-block; padding: .5rem 1rem; border-radius: .375rem; background: #0d6efd; color: #fff; text-decoration: none; }
        a:focus-visible { outline: 3px solid rgba(13, 110, 253, .5); outline-offset: 2px; }
    </style>
</head>
<body>
    <main class="box">
        <p class="code">{{ __('errors.error_code', ['code' => $code]) }}</p>
        <h1>{{ __("errors.http_{$key}.title") }}</h1>
        <p>{{ __("errors.http_{$key}.message") }}</p>
        <a href="{{ url('/') }}">{{ __('common.back_to_home') }}</a>
    </main>
</body>
</html>
