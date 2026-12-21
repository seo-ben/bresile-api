<?php

namespace App\Filament\Widgets;

use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Models\VisaApplication;
use App\Services\CurrencyService;
use App\Support\AdminPermissionRegistry;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverviewWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    public static function canView(): bool
    {
        return AdminPermissionRegistry::currentHasCapability('view_dashboard_enrollments_stats')
            || AdminPermissionRegistry::currentHasCapability('view_dashboard_finance_stats');
    }

    protected function getStats(): array
    {
        $canEnrollStats = AdminPermissionRegistry::currentHasCapability('view_dashboard_enrollments_stats');
        $canFinanceStats = AdminPermissionRegistry::currentHasCapability('view_dashboard_finance_stats');
        $canViewAmounts = AdminPermissionRegistry::currentHasCapability('view_financial_amounts');

        $start = now()->subMonths(5)->startOfMonth();
        $months = collect(range(5, 0))->map(fn (int $i) => now()->subMonths($i)->format('Y-m'))->all();

        $stats = [];

        if ($canEnrollStats) {
            $activeEnrollments = Enrollment::where('status', 'active')->count();
            $totalEnrollments = Enrollment::count();
            $pendingVisas = VisaApplication::where('visa_outcome', 'pending')->count();

            $enrollByMonth = Enrollment::query()
                ->whereRaw('COALESCE(enrolled_at, created_at) >= ?', [$start])
                ->selectRaw('DATE_FORMAT(COALESCE(enrolled_at, created_at), "%Y-%m") as ym, COUNT(*) as cnt')
                ->groupBy('ym')
                ->pluck('cnt', 'ym');
            $enrollChart = array_map(fn (string $ym) => (int) ($enrollByMonth[$ym] ?? 0), $months);

            $visaByMonth = VisaApplication::query()
                ->where('created_at', '>=', $start)
                ->selectRaw('DATE_FORMAT(created_at, "%Y-%m") as ym, COUNT(*) as cnt')
                ->groupBy('ym')
                ->pluck('cnt', 'ym');
            $visaChart = array_map(fn (string $ym) => (int) ($visaByMonth[$ym] ?? 0), $months);

            $stats[] = Stat::make(__('Inscriptions Actives'), (string) $activeEnrollments)
                ->description(__('Sur :count dossiers enregistrés', ['count' => $totalEnrollments]))
                ->descriptionIcon('heroicon-m-academic-cap')
                ->chart($enrollChart)
                ->color('success');

            $stats[] = Stat::make(__('Dossiers Visa VITEM IV'), (string) $pendingVisas)
                ->description(__('Dossiers consulaires en cours d’instruction'))
                ->descriptionIcon('heroicon-m-globe-americas')
                ->chart($visaChart)
                ->color('info');
        }

        if ($canFinanceStats) {
            $pendingPayments = Payment::where('status', 'awaiting_confirmation')->count();

            if ($canViewAmounts) {
                $confirmedPayments = Payment::where('status', 'confirmed')->get(['amount', 'currency', 'confirmed_at', 'created_at']);
                $totalEur = 0.0;
                $payMonthly = array_fill_keys($months, 0.0);
                foreach ($confirmedPayments as $p) {
                    $eur = CurrencyService::convert((float) $p->amount, $p->currency ?: CurrencyService::EUR, CurrencyService::EUR);
                    $totalEur += $eur;
                    $ym = ($p->confirmed_at ?? $p->created_at)?->format('Y-m');
                    if ($ym && array_key_exists($ym, $payMonthly)) {
                        $payMonthly[$ym] += $eur;
                    }
                }

                $mainDisplay = CurrencyService::formatInActiveCurrency($totalEur, CurrencyService::EUR);
                $subDisplay = CurrencyService::formatSubEquivalents($totalEur, CurrencyService::EUR);

                $stats[] = Stat::make(__('Frais Encaissés'), $mainDisplay)
                    ->description("{$subDisplay} • " . ($pendingPayments > 0 ? __(':count à confirmer', ['count' => $pendingPayments]) : __('Tous virements validés')))
                    ->descriptionIcon('heroicon-m-banknotes')
                    ->chart(array_map(fn (float $v) => (int) round($v), array_values($payMonthly)))
                    ->color('primary');
            } else {
                $stats[] = Stat::make(__('Virements à Confirmer'), (string) $pendingPayments)
                    ->description($pendingPayments > 0 ? __(':count à confirmer', ['count' => $pendingPayments]) : __('Tous virements validés'))
                    ->descriptionIcon('heroicon-m-banknotes')
                    ->color('primary');
            }

            $pendingRefunds = RefundRequest::where('status', 'submitted')->count();
            $refundByMonth = RefundRequest::query()
                ->where('created_at', '>=', $start)
                ->selectRaw('DATE_FORMAT(created_at, "%Y-%m") as ym, COUNT(*) as cnt')
                ->groupBy('ym')
                ->pluck('cnt', 'ym');
            $refundChart = array_map(fn (string $ym) => (int) ($refundByMonth[$ym] ?? 0), $months);

            $stats[] = Stat::make(__('Garantie Refus (85%)'), (string) $pendingRefunds)
                ->description(__('Demandes de remboursement à traiter'))
                ->descriptionIcon('heroicon-m-arrow-path')
                ->chart($refundChart)
                ->color($pendingRefunds > 0 ? 'danger' : 'gray');
        }

        return $stats;
    }
}
