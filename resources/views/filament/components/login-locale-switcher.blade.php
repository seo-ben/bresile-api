@php
    $activeLocale = \App\Services\AdminLocaleService::getLocale();
@endphp

<div style="display: flex; justify-content: flex-end; margin-bottom: 0.75rem;">
    <div style="display: inline-flex; align-items: center; gap: 4px; padding: 3px; border-radius: 8px; background: #f1f5f9; border: 1px solid #cbd5e1;">
        <a href="{{ route('admin.switch-locale', 'fr') }}"
           style="padding: 4px 10px; border-radius: 6px; font-size: 12px; font-weight: 700; text-decoration: none; {{ $activeLocale === 'fr' ? 'background: #059669; color: #ffffff;' : 'color: #475569;' }}">
            FR
        </a>
        <a href="{{ route('admin.switch-locale', 'pt_BR') }}"
           style="padding: 4px 10px; border-radius: 6px; font-size: 12px; font-weight: 700; text-decoration: none; {{ $activeLocale === 'pt_BR' ? 'background: #059669; color: #ffffff;' : 'color: #475569;' }}">
            Br
        </a>
    </div>
</div>
