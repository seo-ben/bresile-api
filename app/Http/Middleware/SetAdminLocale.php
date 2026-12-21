<?php

namespace App\Http\Middleware;

use App\Services\AdminLocaleService;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = AdminLocaleService::getLocale();
        app()->setLocale($locale);
        Carbon::setLocale($locale === AdminLocaleService::LOCALE_PT_BR ? 'pt_BR' : 'fr');

        return $next($request);
    }
}
