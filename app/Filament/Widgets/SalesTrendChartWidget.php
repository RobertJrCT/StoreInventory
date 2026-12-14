<?php

namespace App\Filament\Widgets;

use App\Models\Sales;
use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Carbon\CarbonPeriod;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;

class SalesTrendChartWidget extends ChartWidget
{
    use HasWidgetShield;

    protected static ?string $heading = 'Tendencia de montos vendidos';

    protected static ?int $sort = 2;

    protected int | string | array $columnSpan = 1;

    protected static ?string $maxHeight = '300px';

    protected static string $color = 'success';

    public ?string $filter = '30';

    /**
     * @var array<int, array{labels: list<string>, values: list<float>, totalAmount: float, salesCount: int}>
     */
    protected array $trendCache = [];

    protected function getFilters(): ?array
    {
        return [
            '7' => 'Últimos 7 días',
            '15' => 'Últimos 15 días',
            '30' => 'Últimos 30 días',
            '90' => 'Últimos 90 días',
        ];
    }

    public function getDescription(): string | Htmlable | null
    {
        $summary = $this->resolveTrendSummary();
        $count = $summary['salesCount'];
        $countLabel = $count === 1 ? '1 venta' : "{$count} ventas";

        return 'Total en el periodo: $' . number_format($summary['totalAmount'], 2) . " ({$countLabel})";
    }

    protected function getData(): array
    {
        $summary = $this->resolveTrendSummary();

        return [
            'datasets' => [
                [
                    'label' => 'Monto vendido ($)',
                    'data' => $summary['values'],
                    'fill' => 'start',
                    'tension' => 0.35,
                ],
            ],
            'labels' => $summary['labels'],
        ];
    }

    protected function getOptions(): array | RawJs | null
    {
        return [
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                ],
            ],
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @return array{labels: list<string>, values: list<float>, totalAmount: float, salesCount: int}
     */
    protected function resolveTrendSummary(): array
    {
        $rawDays = (int) ($this->filter ?? 30);
        $days = in_array($rawDays, [7, 15, 30, 90], true) ? $rawDays : 30;

        if (isset($this->trendCache[$days])) {
            return $this->trendCache[$days];
        }

        $appTz = config('app.timezone');
        $localTz = $appTz === 'UTC' ? 'America/Lima' : $appTz;

        $endLocal = now($localTz)->endOfDay();
        $startLocal = now($localTz)->subDays($days - 1)->startOfDay();

        $sales = Sales::query()
            ->select(['saleTotal', 'created_at'])
            ->whereBetween('created_at', [
                $startLocal->copy()->setTimezone($appTz),
                $endLocal->copy()->setTimezone($appTz),
            ])
            ->get();

        $dailyTotals = [];
        $totalAmount = 0.0;

        foreach ($sales as $sale) {
            $amount = (float) $sale->saleTotal;
            $totalAmount += $amount;

            $dayKey = $sale->created_at
                ? $sale->created_at->copy()->setTimezone($localTz)->format('Y-m-d')
                : null;

            if ($dayKey !== null) {
                $dailyTotals[$dayKey] = ($dailyTotals[$dayKey] ?? 0.0) + $amount;
            }
        }

        $labels = [];
        $values = [];

        foreach (CarbonPeriod::create($startLocal->copy()->startOfDay(), '1 day', $endLocal->copy()->startOfDay()) as $date) {
            $dayKey = $date->format('Y-m-d');
            $labels[] = $date->format('d/m');
            $values[] = round($dailyTotals[$dayKey] ?? 0.0, 2);
        }

        return $this->trendCache[$days] = [
            'labels' => $labels,
            'values' => $values,
            'totalAmount' => round($totalAmount, 2),
            'salesCount' => $sales->count(),
        ];
    }
}
