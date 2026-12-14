<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\HighRotationProductsWidget;
use App\Filament\Widgets\ImmobilizedStockWidget;
use App\Filament\Widgets\LowStockAlertWidget;
use App\Filament\Widgets\SalesTrendChartWidget;
use App\Filament\Widgets\SupplierPurchasesDistributionChartWidget;
use App\Models\ProductPresentation;
use App\Models\Products;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Widgets\WidgetConfiguration;
use Livewire\Attributes\Url;

class Dashboard extends BaseDashboard
{
    #[Url(as: 'tab')]
    public string $activeTab = 'low_stock';

    protected static string $view = 'filament.pages.dashboard';

    /**
     * Excluye las tablas de alertas de la grilla superior para mostrarlas dentro de pestañas.
     *
     * @return array<class-string<\Filament\Widgets\Widget> | WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        $excludedWidgets = [
            LowStockAlertWidget::class,
            ImmobilizedStockWidget::class,
            HighRotationProductsWidget::class,
            SalesTrendChartWidget::class,
            SupplierPurchasesDistributionChartWidget::class,
        ];

        return array_values(array_filter(
            parent::getWidgets(),
            function (string | WidgetConfiguration $widget) use ($excludedWidgets): bool {
                $widgetClass = $widget instanceof WidgetConfiguration
                    ? $widget->widget
                    : $widget;

                return ! in_array($widgetClass, $excludedWidgets, true);
            },
        ));
    }

    /**
     * @return array<class-string<\Filament\Widgets\Widget> | WidgetConfiguration>
     */
    public function getVisibleChartWidgets(): array
    {
        return $this->filterVisibleWidgets([
            SalesTrendChartWidget::class,
            SupplierPurchasesDistributionChartWidget::class,
        ]);
    }

    /**
     * Construye las pestañas disponibles según los permisos de Filament Shield del usuario.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getStockTabs(): array
    {
        $tabs = [];

        if (LowStockAlertWidget::canView()) {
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

            $tabs['low_stock'] = [
                'label' => 'Alertas de stock mínimo',
                'icon' => 'heroicon-m-exclamation-triangle',
                'badge' => (string) $lowCount,
                'badgeColor' => $outCount > 0 ? 'danger' : ($lowCount > 0 ? 'warning' : 'success'),
                'widget' => LowStockAlertWidget::class,
            ];
        }

        if (ImmobilizedStockWidget::canView()) {
            $immobilizedCount = (int) Products::applyImmobilizedCutoff(
                Products::immobilizedBaseQuery(),
                60,
            )->count();

            $tabs['immobilized'] = [
                'label' => 'Stock inmovilizado',
                'icon' => 'heroicon-m-clock',
                'badge' => (string) $immobilizedCount,
                'badgeColor' => $immobilizedCount > 0 ? 'warning' : 'success',
                'widget' => ImmobilizedStockWidget::class,
            ];
        }

        if (HighRotationProductsWidget::canView()) {
            $highRotationCount = (int) Products::applyHighRotationFilter(Products::query())->count();

            $tabs['high_rotation'] = [
                'label' => 'Productos con mayor rotación',
                'icon' => 'heroicon-m-arrow-path',
                'badge' => (string) $highRotationCount,
                'badgeColor' => $highRotationCount > 0 ? 'primary' : 'gray',
                'widget' => HighRotationProductsWidget::class,
            ];
        }

        return $tabs;
    }

    /**
     * @param  array<string, array<string, mixed>>  $tabs
     */
    public function getActiveStockTabKey(array $tabs): ?string
    {
        if (empty($tabs)) {
            return null;
        }

        if (array_key_exists($this->activeTab, $tabs)) {
            return $this->activeTab;
        }

        return array_key_first($tabs);
    }
}
