<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $navigationLabel = 'Accueil';

    public static function getNavigationLabel(): string
    {
        return __('Accueil');
    }

    public function getHeading(): string
    {
        return '';
    }
}

