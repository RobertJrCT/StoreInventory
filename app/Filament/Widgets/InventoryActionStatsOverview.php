<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\PurchasesResource;
use App\Filament\Resources\SalesResource;
use App\Models\ProductPresentation;
use App\Models\Products;
use App\Models\Sales;
use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class InventoryActionStatsOverview extends BaseWidget
{
    use HasWidgetShield;

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $leaves = ProductPresentation::computeAllLeafStocks();

        $lowCount = 0;
        $outCount = 0;

        foreach ($leaves as $leaf) {
            if ($leaf['virtualStock'] < 50) {
                $lowCount++;
                if ($leaf['virtualStock'] === 0) {
                    $outCount++;
                }
            }
        }

        $reorderCount = $lowCount - $outCount;

        $immobilized = Products::applyImmobilizedCutoff(Products::immobilizedBaseQuery(), 60)->get();
        $immobilizedCount = $immobilized->count();
        $immobilizedValue = (float) $immobilized->sum('immobilized_value');

        $localTz = config('app.timezone') === 'UTC' ? 'America/Lima' : config('app.timezone');
        $nowLocal = now($localTz);
        $startOfDay = $nowLocal->copy()->startOfDay()->setTimezone(config('app.timezone'));
        $endOfDay = $nowLocal->copy()->endOfDay()->setTimezone(config('app.timezone'));

        $todaySalesQuery = Sales::whereBetween('created_at', [$startOfDay, $endOfDay]);
        $todaySalesTotal = (float) (clone $todaySalesQuery)->sum('saleTotal');
        $todaySalesCount = (int) (clone $todaySalesQuery)->count();

        return [
            Stat::make('Ventas del día', '$' . number_format($todaySalesTotal, 2))
                ->description(match ($todaySalesCount) {
                    0 => 'Sin ventas registradas hoy',
                    1 => '1 venta registrada hoy',
                    default => "{$todaySalesCount} ventas registradas hoy",
                })
                ->descriptionIcon('heroicon-m-banknotes')
                ->color($todaySalesCount > 0 ? 'success' : 'gray')
                ->url(SalesResource::getUrl('create')),

            Stat::make('Alertas de stock mínimo (< 50)', (string) $lowCount)
                ->description($lowCount > 0 ? "{$outCount} agotados · {$reorderCount} por reordenar" : 'Todo el inventario sobre el punto de reorden')
                ->descriptionIcon($lowCount > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
                ->color($outCount > 0 ? 'danger' : ($lowCount > 0 ? 'warning' : 'success')),

            Stat::make('Productos agotados', (string) $outCount)
                ->description($outCount > 0 ? 'Requieren compra inmediata' : 'Sin quiebres de stock')
                ->descriptionIcon($outCount > 0 ? 'heroicon-m-x-circle' : 'heroicon-m-check-circle')
                ->color($outCount > 0 ? 'danger' : 'success')
                ->url(PurchasesResource::getUrl('create')),

            Stat::make('Stock inmovilizado (+60 días)', (string) $immobilizedCount)
                ->description('Valor estimado en stock: $' . number_format($immobilizedValue, 2))
                ->descriptionIcon('heroicon-m-clock')
                ->color($immobilizedCount > 0 ? 'warning' : 'success'),
        ];
    }
}
