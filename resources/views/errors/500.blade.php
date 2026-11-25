{{--
    The page for an unexpected error. Self-contained (no database, no layout), so it shows even
    when what failed is the database or the layout itself.
--}}
@php($rtl = app()->getLocale() === 'ar')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('ui.error_pages.500.title') }}</title>
    <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}">
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f8fafc; color: #0f172a;
            font-family: "IBM Plex Sans Arabic", system-ui, -apple-system, "Segoe UI", sans-serif; }
        main { max-width: 32rem; padding: 2rem 1.25rem; text-align: center; }
        .mark { width: 4rem; height: 4rem; margin: 0 auto; border-radius: 1rem; background: #0ea5e9; color: #4f46e5; display: grid; place-items: center; font-size: 2rem; font-weight: 700; }
        .code { margin: 1.5rem 0 0; font-size: 4.5rem; font-weight: 700; line-height: 1; color: #4f46e5; }
        h1 { margin: 1.25rem 0 0; font-size: 1.6rem; }
        p { margin: 1rem 0 0; line-height: 1.7; color: #4b5563; }
        .actions { margin-top: 2rem; display: flex; flex-wrap: wrap; justify-content: center; gap: .75rem; }
        a, button { display: inline-flex; align-items: center; border-radius: .75rem; padding: .75rem 1.25rem; font: inherit; font-size: .9rem; font-weight: 600; text-decoration: none; cursor: pointer; border: 0; }
        .primary { background: #4f46e5; color: #fff; }
        .secondary { background: #fff; color: #4f46e5; box-shadow: inset 0 0 0 1px #c9d6c8; }
    </style>
</head>
<body>
    <main data-test="error-500">
        <div class="mark" aria-hidden="true">!</div>
        <p class="code" aria-hidden="true">500</p>
        <h1>{{ __('ui.error_pages.500.title') }}</h1>
        <p>{{ __('ui.error_pages.500.body') }}</p>
        <div class="actions">
            <button type="button" class="primary" onclick="location.reload()">{{ __('ui.error_pages.500.retry') }}</button>
            <a href="{{ url('/') }}" class="secondary">{{ __('ui.error_pages.home') }}</a>
        </div>
    </main>
</body>
</html>
