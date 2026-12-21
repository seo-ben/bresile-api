<?php

namespace App\Services;

use Illuminate\Support\Facades\Cookie;

class AdminLocaleService
{
    public const LOCALE_FR = 'fr';
    public const LOCALE_PT_BR = 'pt_BR';

    public const SUPPORTED = [
        self::LOCALE_FR,
        self::LOCALE_PT_BR,
    ];

    public static function normalize(?string $locale): string
    {
        $raw = strtolower(trim((string) $locale));

        if (in_array($raw, ['pt', 'pt_br', 'pt-br', 'ptbr'], true)) {
            return self::LOCALE_PT_BR;
        }

        return self::LOCALE_FR;
    }

    public static function getLocale(): string
    {
        $sessionLocale = session('admin_locale');
        if (is_string($sessionLocale) && in_array($sessionLocale, self::SUPPORTED, true)) {
            return $sessionLocale;
        }

        $cookieLocale = request()?->cookie('admin_locale');
        if (is_string($cookieLocale) && $cookieLocale !== '') {
            return self::normalize($cookieLocale);
        }

        return self::LOCALE_FR;
    }

    public static function setLocale(string $locale): string
    {
        $normalized = self::normalize($locale);
        session(['admin_locale' => $normalized]);
        Cookie::queue('admin_locale', $normalized, 60 * 24 * 365);
        app()->setLocale($normalized);

        return $normalized;
    }
}
