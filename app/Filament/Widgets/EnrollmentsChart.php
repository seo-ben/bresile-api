<?php

namespace App\Filament\Widgets;

use App\Models\Enrollment;
use App\Models\VisaApplication;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Builder;

class EnrollmentsChart extends ChartWidget
{
    protected static ?int $sort = 3;

    public static function canView(): bool
    {
        return \App\Support\AdminPermissionRegistry::currentHasCapability('view_dashboard_enrollments_stats');
    }

    protected ?string $heading = 'Progression des Inscriptions & Mobilité VITEM IV';

    public function getHeading(): ?string
    {
        return __('Progression des Inscriptions & Mobilité VITEM IV');
    }

    protected ?string $maxHeight = '280px';

    protected function getData(): array
    {
        $start = now()->subMonths(7)->startOfMonth();

        $enrollmentsByMonth = Enrollment::query()
            ->whereRaw('COALESCE(enrolled_at, created_at) >= ?', [$start])
            ->selectRaw('DATE_FORMAT(COALESCE(enrolled_at, created_at), "%Y-%m") as ym, COUNT(*) as cnt')
            ->groupBy('ym')
            ->pluck('cnt', 'ym');

        $visasByMonth = VisaApplication::query()
            ->where(function (Builder $query) {
                $query->whereDoesntHave('enrollment')
                    ->orWhereHas('enrollment', function (Builder $eq) {
                        $eq->whereNull('visa_type')
                            ->orWhere('visa_type', '!=', 'visitor_visa');
                    });
            })
            ->whereRaw('COALESCE(submitted_at, created_at) >= ?', [$start])
            ->selectRaw('DATE_FORMAT(COALESCE(submitted_at, created_at), "%Y-%m") as ym, COUNT(*) as cnt')
            ->groupBy('ym')
            ->pluck('cnt', 'ym');

        $labels = [];
        $enrollmentSeries = [];
        $visaSeries = [];

        $locale = app()->getLocale() === 'pt_BR' ? 'pt_BR' : 'fr';

        for ($i = 7; $i >= 0; $i--) {
            $month = now()->subMonths($i)->startOfMonth();
            $ym = $month->format('Y-m');
            $labels[] = ucfirst(Carbon::parse($month)->locale($locale)->translatedFormat('M'));
            $enrollmentSeries[] = (int) ($enrollmentsByMonth[$ym] ?? 0);
            $visaSeries[] = (int) ($visasByMonth[$ym] ?? 0);
        }

        return [
            'datasets' => [
                [
                    'label' => __('Inscriptions Portugais Brésilien'),
                    'data' => $enrollmentSeries,
                    'borderColor' => '#10b981',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.15)',
                    'fill' => true,
                    'tension' => 0.4,
                ],
                [
                    'label' => __('Dossiers Visa VITEM IV Déposés'),
                    'data' => $visaSeries,
                    'borderColor' => '#0284c7',
                    'backgroundColor' => 'rgba(2, 132, 199, 0.10)',
                    'fill' => true,
                    'tension' => 0.4,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
