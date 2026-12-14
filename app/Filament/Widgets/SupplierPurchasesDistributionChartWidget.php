<?php

namespace App\Filament\Widgets;

use App\Models\PurchaseDetails;
use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Filament\Widgets\Widget;

class SupplierPurchasesDistributionChartWidget extends Widget
{
    use HasWidgetShield;

    protected static string $view = 'filament.widgets.supplier-purchases-treemap-widget';

    protected static ?int $sort = 3;

    protected int | string | array $columnSpan = 1;

    public ?string $filter = 'all';

    /**
     * @var array<string, array{items: list<array<string, mixed>>, grandTotal: float, topName: ?string, isEmpty: bool}>
     */
    protected array $treemapCache = [];

    public function getHeading(): string
    {
        return 'Distribución de proveedores';
    }

    /**
     * @return array<string, string>
     */
    public function getFilters(): array
    {
        return [
            '30' => 'Últimos 30 días',
            '90' => 'Últimos 90 días',
            'all' => 'Todo el historial',
        ];
    }

    public function getDescription(): string
    {
        $data = $this->getTreemapData();

        return 'Total comprado: $' . number_format($data['grandTotal'], 2);
    }

    /**
     * @return array{items: list<array<string, mixed>>, grandTotal: float, topName: ?string, isEmpty: bool}
     */
    public function getTreemapData(): array
    {
        $period = in_array($this->filter, ['30', '90', 'all'], true) ? $this->filter : 'all';

        if (isset($this->treemapCache[$period])) {
            return $this->treemapCache[$period];
        }

        $since = match ($period) {
            '30', '90' => now()->subDays((int) $period),
            default => null,
        };

        $rows = PurchaseDetails::query()
            ->join('suppliers', 'suppliers.supplierId', '=', 'purchase_details.supplierId')
            ->when($since, fn ($q) => $q->where('purchase_details.created_at', '>=', $since))
            ->select('suppliers.supplierId', 'suppliers.supplierName')
            ->selectRaw('COALESCE(SUM(COALESCE(purchase_details.subtotalPDetail, purchase_details.quantity * purchase_details.unitPurchasePrice)), 0) AS total_purchased')
            ->selectRaw('COUNT(DISTINCT purchase_details.purchaseId) AS purchases_count')
            ->groupBy('suppliers.supplierId', 'suppliers.supplierName')
            ->havingRaw('total_purchased > 0')
            ->orderByDesc('total_purchased')
            ->get();

        if ($rows->isEmpty()) {
            return $this->treemapCache[$period] = [
                'items' => [],
                'grandTotal' => 0.0,
                'topName' => null,
                'isEmpty' => true,
            ];
        }

        $grandTotal = (float) $rows->sum('total_purchased');
        $topName = (string) $rows->first()->supplierName;

        $segments = $rows->take(8)->map(fn ($row): array => [
            'name' => (string) $row->supplierName,
            'amount' => round((float) $row->total_purchased, 2),
            'purchasesCount' => (int) $row->purchases_count,
        ])->values()->all();

        if ($rows->count() > 8) {
            $rest = $rows->slice(8);
            $othersAmount = (float) $rest->sum('total_purchased');
            if ($othersAmount > 0) {
                $segments[] = [
                    'name' => 'Otros',
                    'amount' => round($othersAmount, 2),
                    'purchasesCount' => (int) $rest->sum('purchases_count'),
                ];
            }
        }

        $palette = ['#f59e0b', '#3b82f6', '#10b981', '#8b5cf6', '#ef4444', '#06b6d4', '#ec4899', '#6366f1', '#64748b'];

        foreach ($segments as $index => &$segment) {
            $segment['percentage'] = $grandTotal > 0 ? round(($segment['amount'] / $grandTotal) * 100, 1) : 0.0;
            $segment['color'] = $palette[$index % count($palette)];
        }
        unset($segment);

        $layoutItems = static::computeSquarifiedLayout($segments);

        return $this->treemapCache[$period] = [
            'items' => $layoutItems,
            'grandTotal' => round($grandTotal, 2),
            'topName' => $topName,
            'isEmpty' => false,
        ];
    }

    /**
     * Calcula un diseño Squarified Treemap (Bruls, Huizing & van Wijk) en coordenadas porcentuales [0..100].
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public static function computeSquarifiedLayout(array $items, float $canvasWidth = 100.0, float $canvasHeight = 60.0): array
    {
        $validItems = array_values(array_filter(
            $items,
            fn (array $item): bool => ((float) ($item['amount'] ?? 0)) > 0,
        ));

        if (empty($validItems)) {
            return [];
        }

        usort($validItems, fn (array $a, array $b): int => (float) $b['amount'] <=> (float) $a['amount']);

        $totalValue = array_sum(array_column($validItems, 'amount'));
        $totalArea = $canvasWidth * $canvasHeight;

        foreach ($validItems as &$item) {
            $item['_area'] = ((float) $item['amount'] / $totalValue) * $totalArea;
        }
        unset($item);

        $worstRatio = static function (array $row, float $shortSide): float {
            if (empty($row) || $shortSide <= 0) {
                return PHP_FLOAT_MAX;
            }

            $areas = array_column($row, '_area');
            $sum = array_sum($areas);
            $max = max($areas);
            $min = min($areas);

            if ($sum <= 0 || $min <= 0) {
                return PHP_FLOAT_MAX;
            }

            $sumSq = $sum * $sum;
            $sideSq = $shortSide * $shortSide;

            return max(($sideSq * $max) / $sumSq, $sumSq / ($sideSq * $min));
        };

        $placed = [];
        $rect = [
            'x' => 0.0,
            'y' => 0.0,
            'w' => $canvasWidth,
            'h' => $canvasHeight,
        ];

        $layoutRow = static function (array $row) use (&$rect, &$placed, $canvasWidth, $canvasHeight): void {
            if (empty($row)) {
                return;
            }

            $rowArea = array_sum(array_column($row, '_area'));
            $horizontalSplit = $rect['w'] >= $rect['h'];

            if ($horizontalSplit) {
                $stripWidth = $rect['h'] > 0 ? ($rowArea / $rect['h']) : 0.0;
                $curY = $rect['y'];

                foreach ($row as $item) {
                    $itemHeight = $stripWidth > 0 ? ($item['_area'] / $stripWidth) : 0.0;
                    $widthPct = ($stripWidth / $canvasWidth) * 100.0;
                    $heightPct = ($itemHeight / $canvasHeight) * 100.0;

                    unset($item['_area']);
                    $placed[] = [
                        ...$item,
                        'left' => round(($rect['x'] / $canvasWidth) * 100.0, 4),
                        'top' => round(($curY / $canvasHeight) * 100.0, 4),
                        'width' => round($widthPct, 4),
                        'height' => round($heightPct, 4),
                        'areaPct' => round(($widthPct * $heightPct) / 100.0, 2),
                    ];

                    $curY += $itemHeight;
                }

                $rect['x'] += $stripWidth;
                $rect['w'] = max(0.0, $rect['w'] - $stripWidth);
            } else {
                $stripHeight = $rect['w'] > 0 ? ($rowArea / $rect['w']) : 0.0;
                $curX = $rect['x'];

                foreach ($row as $item) {
                    $itemWidth = $stripHeight > 0 ? ($item['_area'] / $stripHeight) : 0.0;
                    $widthPct = ($itemWidth / $canvasWidth) * 100.0;
                    $heightPct = ($stripHeight / $canvasHeight) * 100.0;

                    unset($item['_area']);
                    $placed[] = [
                        ...$item,
                        'left' => round(($curX / $canvasWidth) * 100.0, 4),
                        'top' => round(($rect['y'] / $canvasHeight) * 100.0, 4),
                        'width' => round($widthPct, 4),
                        'height' => round($heightPct, 4),
                        'areaPct' => round(($widthPct * $heightPct) / 100.0, 2),
                    ];

                    $curX += $itemWidth;
                }

                $rect['y'] += $stripHeight;
                $rect['h'] = max(0.0, $rect['h'] - $stripHeight);
            }
        };

        $row = [];
        foreach ($validItems as $item) {
            if (empty($row)) {
                $row[] = $item;
                continue;
            }

            $shortSide = min($rect['w'], $rect['h']);
            $currentWorst = $worstRatio($row, $shortSide);
            $nextWorst = $worstRatio([...$row, $item], $shortSide);

            if ($nextWorst <= $currentWorst) {
                $row[] = $item;
            } else {
                $layoutRow($row);
                $row = [$item];
            }
        }

        if (! empty($row)) {
            $layoutRow($row);
        }

        return $placed;
    }
}
