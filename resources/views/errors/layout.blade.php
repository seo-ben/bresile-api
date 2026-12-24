@php
    try {
        $locale = \App\Services\AdminLocaleService::getLocale();
        app()->setLocale($locale);
    } catch (\Throwable) {
        $locale = app()->getLocale();
    }

    try {
        $branding = \App\Services\SiteSettingsService::get();
        $logoUrl = \App\Services\SiteSettingsService::getLogoUrl($branding);
        $siteName = $branding['site_name'] ?: 'EDUCULT';
    } catch (\Throwable) {
        $logoUrl = asset('logo.png') . '?v=' . (@filemtime(public_path('logo.png')) ?: '2');
        $siteName = 'EDUCULT';
    }

    $homeUrl = url('/admin');
    try {
        $user = \App\Support\AdminPermissionRegistry::currentUser();
        if (! $user || ! $user->isStaff()) {
            $homeUrl = url('/');
        }
    } catch (\Throwable) {
        // Keep default /admin fallback
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ $title }} — {{ $siteName }}</title>
    <link rel="icon" href="{{ $logoUrl }}" />
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 20px;
            padding: 24px;
            background: #ffffff;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif;
        }
        .illustration {
            width: 300px;
            max-width: 100%;
            height: auto;
            display: block;
        }
        .back-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 20px;
            border-radius: 10px;
            background: #059669;
            color: #ffffff;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            transition: background 0.15s ease;
        }
        .back-link:hover { background: #047857; }
    </style>
</head>
<body>
    <img class="illustration" src="{{ $illustration }}" alt="{{ $title }}" />
    <a href="{{ $homeUrl }}" class="back-link">{{ __('Retour au tableau de bord') }}</a>
</body>
</html>
