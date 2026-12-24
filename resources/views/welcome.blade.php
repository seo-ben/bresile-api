@php
    try {
        $branding = \App\Services\SiteSettingsService::get();
        $siteName = $branding['site_name'] ?: config('app.name', 'EDUCULT');
        $faviconUrl = \App\Services\SiteSettingsService::getLogoUrl($branding);
    } catch (\Throwable) {
        $siteName = config('app.name', 'EDUCULT');
        $faviconUrl = asset('logo.png');
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $siteName }}</title>
    <link rel="icon" type="image/png" href="{{ $faviconUrl }}">
    <style>
        @layer base, stage;

        @layer base {
            :root {
                --bg-core: #071329;
                --bg-edge: #030711;
                --ring-primary: rgba(56, 189, 248, 0.72);
                --ring-secondary: rgba(16, 185, 129, 0.68);
                --ring-accent: rgba(251, 191, 36, 0.56);
                --cycle-duration: 14s;
                --ring-count: 14;
            }

            html,
            body {
                margin: 0;
                padding: 0;
                inline-size: 100%;
                block-size: 100%;
                overflow: hidden;
                background: radial-gradient(circle at center, var(--bg-core) 0%, var(--bg-edge) 75%);
            }
        }

        @layer stage {
            .infinity-stage {
                position: fixed;
                inset: 0;
                display: grid;
                place-items: center;
                overflow: hidden;
            }

            .center-point {
                position: absolute;
                inline-size: 10px;
                block-size: 10px;
                border-radius: 50%;
                background: radial-gradient(circle, #ffffff 0%, var(--ring-primary) 60%, transparent 100%);
                box-shadow: 0 0 24px 6px rgba(56, 189, 248, 0.45);
            }

            .ring {
                position: absolute;
                inline-size: 135vmax;
                block-size: 135vmax;
                border-radius: 50%;
                border: 2px solid var(--ring-primary);
                box-shadow:
                    0 0 18px rgba(56, 189, 248, 0.16),
                    inset 0 0 18px rgba(56, 189, 248, 0.12);
                pointer-events: none;
                transform: scale(calc(0.03 + var(--i) * 0.072));
                opacity: calc(0.88 - var(--i) * 0.055);
            }

            .ring:nth-child(3n + 2) {
                border-color: var(--ring-secondary);
                box-shadow:
                    0 0 18px rgba(16, 185, 129, 0.16),
                    inset 0 0 18px rgba(16, 185, 129, 0.12);
            }

            .ring:nth-child(3n + 3) {
                border-color: var(--ring-accent);
                box-shadow:
                    0 0 16px rgba(251, 191, 36, 0.14),
                    inset 0 0 16px rgba(251, 191, 36, 0.1);
            }

            @media (prefers-reduced-motion: no-preference) {
                .ring {
                    will-change: transform, opacity;
                    animation: infinity-circles var(--cycle-duration) linear infinite;
                    animation-delay: calc(var(--i) * -1s);
                }
            }

            @keyframes infinity-circles {
                0% {
                    transform: scale(0.012);
                    opacity: 0;
                }
                14% {
                    transform: scale(0.034);
                    opacity: 0.88;
                }
                34% {
                    transform: scale(0.09);
                    opacity: 0.94;
                }
                56% {
                    transform: scale(0.24);
                    opacity: 0.78;
                }
                78% {
                    transform: scale(0.58);
                    opacity: 0.48;
                }
                100% {
                    transform: scale(1.25);
                    opacity: 0;
                }
            }
        }
    </style>
</head>
<body>
    <main class="infinity-stage" aria-label="{{ $siteName }}">
        <div class="center-point" aria-hidden="true"></div>
        @for ($i = 0; $i < 14; $i++)
            <div class="ring" style="--i: {{ $i }};" aria-hidden="true"></div>
        @endfor
    </main>
</body>
</html>
