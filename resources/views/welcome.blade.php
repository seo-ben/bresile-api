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
                --bg-page: #ffffff;
            }

            html,
            body {
                margin: 0;
                padding: 0;
                inline-size: 100%;
                block-size: 100%;
                overflow: hidden;
                background-color: var(--bg-page);
            }
        }

        @layer stage {
            .infinity-stage {
                position: fixed;
                inset: 0;
                inline-size: 100%;
                block-size: 100%;
                background-color: var(--bg-page);
            }

            #infinity-canvas {
                display: block;
                inline-size: 100%;
                block-size: 100%;
            }
        }
    </style>
</head>
<body>
    <main class="infinity-stage" aria-label="{{ $siteName }}">
        <canvas id="infinity-canvas" aria-hidden="true"></canvas>
    </main>

    <script>
        (() => {
            const canvas = document.getElementById('infinity-canvas');
            if (!canvas) return;
            const ctx = canvas.getContext('2d', { alpha: false });
            if (!ctx) return;

            // Palette officielle du site sur fond blanc
            const PALETTE = ['#1877F2', '#00A868', '#FF6A00'];
            const RING_COUNT = 16;
            const RINGS_PER_SECOND = 0.85;
            const MIN_RADIUS = 3;

            const reducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
            let width = 0;
            let height = 0;
            let maxRadius = 0;
            let dpr = 1;
            let rafId = null;
            let startTime = null;

            function smoothstep(edge0, edge1, x) {
                const t = Math.max(0, Math.min(1, (x - edge0) / (edge1 - edge0)));
                return t * t * (3 - 2 * t);
            }

            function resize() {
                dpr = Math.min(window.devicePixelRatio || 1, 2);
                width = window.innerWidth;
                height = window.innerHeight;
                canvas.width = Math.max(1, Math.floor(width * dpr));
                canvas.height = Math.max(1, Math.floor(height * dpr));
                maxRadius = Math.hypot(width / 2, height / 2) * 1.08;
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            }

            function drawFrame(elapsedSeconds) {
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, width, height);

                const cx = width / 2;
                const cy = height / 2;
                const cursor = elapsedSeconds * RINGS_PER_SECOND;
                const headId = Math.floor(cursor);
                const ratio = maxRadius / MIN_RADIUS;

                for (let k = RING_COUNT - 1; k >= 0; k--) {
                    const id = headId - k;
                    const progress = (cursor - id) / RING_COUNT;
                    if (progress <= 0 || progress >= 1) continue;

                    const radius = MIN_RADIUS * Math.pow(ratio, progress);
                    const fadeIn = smoothstep(0, 0.08, progress);
                    const fadeOut = 1 - smoothstep(0.84, 1, progress);
                    const alpha = Math.max(0, Math.min(1, fadeIn * fadeOut * 0.85));

                    if (alpha <= 0.004) continue;

                    const colorIndex = ((id % PALETTE.length) + PALETTE.length) % PALETTE.length;
                    ctx.beginPath();
                    ctx.arc(cx, cy, radius, 0, Math.PI * 2);
                    ctx.strokeStyle = PALETTE[colorIndex];
                    ctx.globalAlpha = alpha;
                    ctx.lineWidth = 1.6 + progress * 1.2;
                    ctx.stroke();
                }

                // Point central discret sur fond blanc
                ctx.globalAlpha = 0.9;
                ctx.beginPath();
                ctx.arc(cx, cy, 3.5, 0, Math.PI * 2);
                ctx.fillStyle = '#1877F2';
                ctx.fill();
                ctx.globalAlpha = 1;
            }

            function loop(timestamp) {
                if (startTime === null) startTime = timestamp;
                const elapsed = (timestamp - startTime) / 1000;
                drawFrame(elapsed);
                rafId = window.requestAnimationFrame(loop);
            }

            function syncMotion() {
                if (rafId !== null) {
                    window.cancelAnimationFrame(rafId);
                    rafId = null;
                }
                if (reducedMotionQuery.matches) {
                    drawFrame(0);
                } else {
                    startTime = null;
                    rafId = window.requestAnimationFrame(loop);
                }
            }

            resize();
            window.addEventListener('resize', () => {
                resize();
                if (reducedMotionQuery.matches) drawFrame(0);
            });
            reducedMotionQuery.addEventListener('change', syncMotion);
            syncMotion();
        })();
    </script>
</body>
</html>
