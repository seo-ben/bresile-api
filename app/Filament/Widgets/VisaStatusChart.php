<?php

namespace App\Filament\Widgets;

use App\Models\VisaApplication;
use Filament\Widgets\ChartWidget;

class VisaStatusChart extends ChartWidget
{
    protected static ?int $sort = 4;

    public static function canView(): bool
    {
        return \App\Support\AdminPermissionRegistry::currentHasCapability('view_dashboard_enrollments_stats');
    }

    protected ?string $heading = 'Répartition des Décisions Consulaires (Visas)';

    public function getHeading(): ?string
    {
        return __('Répartition des Décisions Consulaires (Visas)');
    }

    protected ?string $maxHeight = '280px';

    protected function getData(): array
    {
        $pending = VisaApplication::where('visa_outcome', 'pending')->count();
        $refused = VisaApplication::where('visa_outcome', 'refused')->count();
        $granted = VisaApplication::where('visa_outcome', 'granted')->count();

        return [
            'datasets' => [
                [
                    'label' => __('Dossiers Visa'),
                    'data' => [$granted, $pending, $refused],
                    'backgroundColor' => [
                        '#10b981', // Vert émeraude (Accordé)
                        '#0284c7', // Bleu ciel (En instruction)
                        '#f59e0b', // Ambre (Refus - Garantie 85% active)
                    ],
                    'borderWidth' => 2,
                    'borderColor' => '#ffffff',
                ],
            ],
            'labels' => [
                __('Visas Accordés / Partis (:count)', ['count' => $granted]),
                __('En Instruction Consulaire (:count)', ['count' => $pending]),
                __('Refusés (Garantie 85% appliquée : :count)', ['count' => $refused]),
            ],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
