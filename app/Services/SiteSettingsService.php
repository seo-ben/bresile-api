<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Storage;

class SiteSettingsService
{
    public const KEY = 'site.branding';

    public static function defaults(): array
    {
        return [
            'site_name'       => 'EDUCULT',
            'tagline_fr'      => 'ÉCOLE DE PORTUGAIS & MOBILITÉ AU BRÉSIL',
            'tagline_en'      => 'PORTUGUESE SCHOOL & STUDENT MOBILITY IN BRAZIL',
            'tagline_pt'      => 'ESCOLA DE PORTUGUÊS & MOBILIDADE NO BRASIL',
            'logo_path'       => null,
            'logo_data_uri'   => null,
            'contact_email'        => 'contact@educult.com.br',
            'contact_phone'        => '+55 61 99999-0000',
            'show_email_in_footer' => true,
            'show_phone_in_footer' => true,
            'contact_address'      => 'Brasília, Distrito Federal — Brésil',
            'website_url'          => 'https://educult.com.br',
            'cert_director_name'   => 'Direction Pédagogique EDUCULT',
            'cert_director_title'  => 'Direction des Admissions & Mobilité Internationale',
            'cert_weekly_hours'    => '20 heures / semaine (Minimum consulaire VITEM IV respecté)',
            'cert_legal_footer'       => 'Document officiel sécurisé et vérifiable par QR Code. Valable pour les démarches consulaires et administratives.',
            'alt_payment_url'         => 'https://passerellepaiement.wasmer.app',
            'alt_payment_gateway_url' => 'https://passerellepaiement.wasmer.app/api/v1',
            'alt_payment_public_key'  => 'PAY_PK_A3D8BA20D5EC4423A9DE8C8D03D1983D',
        ];
    }

    public static function get(): array
    {
        $defaults = self::defaults();

        try {
            $setting = AppSetting::where('setting_key', self::KEY)->first();
            if ($setting && $setting->value_json) {
                $decoded = is_array($setting->value_json)
                    ? $setting->value_json
                    : json_decode((string) $setting->value_json, true);
                if (is_array($decoded)) {
                    return array_merge($defaults, $decoded);
                }
            }
        } catch (\Throwable) {
            // Fallback to defaults
        }

        return $defaults;
    }

    public static function save(array $data): array
    {
        $existing = self::get();
        $merged = array_merge($existing, $data);
        $merged['show_email_in_footer'] = (bool) ($merged['show_email_in_footer'] ?? true);
        $merged['show_phone_in_footer'] = (bool) ($merged['show_phone_in_footer'] ?? true);
        $merged['logo_data_uri'] = self::resolveLogoDataUri(
            $merged['logo_path'] ?? null,
            $existing['logo_path'] ?? null,
            $existing['logo_data_uri'] ?? null,
        );

        AppSetting::updateOrCreate(
            ['setting_key' => self::KEY],
            [
                'value_json'  => json_encode($merged, JSON_UNESCAPED_UNICODE),
                'description' => 'Identité du site : Logo, nom, slogan multilingue et coordonnées de contact',
                'updated_at'  => now(),
            ]
        );

        return $merged;
    }

    public static function resolveLogoDataUri(?string $logoPath, ?string $previousPath = null, ?string $previousUri = null): ?string
    {
        if (empty($logoPath)) {
            return null;
        }

        $relativePath = ltrim($logoPath, '/');
        if (Storage::disk('public')->exists($relativePath)) {
            $bytes = Storage::disk('public')->get($relativePath);
            if ($bytes !== null && $bytes !== '') {
                $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
                $mime = match ($ext) {
                    'svg'  => 'image/svg+xml',
                    'png'  => 'image/png',
                    'webp' => 'image/webp',
                    'gif'  => 'image/gif',
                    'jpg', 'jpeg' => 'image/jpeg',
                    default => (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'image/png',
                };

                return 'data:' . $mime . ';base64,' . base64_encode($bytes);
            }
        }

        if ($logoPath === $previousPath && ! empty($previousUri)) {
            return $previousUri;
        }

        return null;
    }

    public static function getLogoUrl(?array $settings = null): string
    {
        $settings = $settings ?? self::get();
        if (! empty($settings['logo_data_uri'])) {
            return url('/branding-logo') . '?v=' . substr(md5((string) $settings['logo_data_uri']), 0, 8);
        }
        if (! empty($settings['logo_path']) && $settings['logo_path'] !== 'site_branding/logo.png') {
            return asset('storage/' . ltrim($settings['logo_path'], '/'));
        }

        $ver = @filemtime(public_path('logo.png')) ?: '2';
        return asset('logo.png') . '?v=' . $ver;
    }

    public static function getTaglineForLocale(string $lang = 'fr', ?array $settings = null): string
    {
        $settings = $settings ?? self::get();
        $lang = strtolower(substr($lang, 0, 2));

        return match ($lang) {
            'en' => $settings['tagline_en'] ?: $settings['tagline_fr'],
            'pt' => $settings['tagline_pt'] ?: $settings['tagline_fr'],
            default => $settings['tagline_fr'],
        };
    }

    public static function toPublicArray(string $lang = 'fr'): array
    {
        $s = self::get();

        return [
            'site_name'       => $s['site_name'],
            'tagline'         => self::getTaglineForLocale($lang, $s),
            'tagline_fr'      => $s['tagline_fr'],
            'tagline_en'      => $s['tagline_en'],
            'tagline_pt'      => $s['tagline_pt'],
            'logo_url'        => self::getLogoUrl($s),
            'contact_email'       => $s['contact_email'],
            'contact_phone'       => $s['contact_phone'],
            'show_email_in_footer' => (bool) ($s['show_email_in_footer'] ?? true),
            'show_phone_in_footer' => (bool) ($s['show_phone_in_footer'] ?? true),
            'contact_address'     => $s['contact_address'],
            'website_url'         => $s['website_url'],
            'cert_director_name'  => $s['cert_director_name'],
            'cert_director_title' => $s['cert_director_title'],
            'cert_weekly_hours'   => $s['cert_weekly_hours'],
            'cert_legal_footer'   => $s['cert_legal_footer'],
            'alt_payment_url'     => $s['alt_payment_url'] ?: 'https://passerellepaiement.wasmer.app',
        ];
    }
}
