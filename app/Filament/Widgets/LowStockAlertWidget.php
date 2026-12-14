<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\PurchasesResource;
use App\Models\ProductPresentation;
use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Filament\Support\Enums\ActionSize;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class LowStockAlertWidget extends BaseWidget
{
    use HasWidgetShield;

    protected static ?int $sort = 4;

    protected int | string | array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $leaves = ProductPresentation::computeAllLeafStocks();

        $lowLeaves = array_filter(
            $leaves,
            fn (array $leaf): bool => $leaf['virtualStock'] < 50,
        );

        uasort($lowLeaves, fn (array $a, array $b): int => $a['virtualStock'] <=> $b['virtualStock']);

        $stockMap = [];
        foreach ($lowLeaves as $id => $leaf) {
            $stockMap[$id] = $leaf['virtualStock'];
        }

        $orderedIds = array_keys($lowLeaves);

        $query = empty($orderedIds)
            ? ProductPresentation::query()->whereRaw('1 = 0')
            : ProductPresentation::query()
                ->with('product')
                ->whereIn('presentationId', $orderedIds)
                ->orderByRaw('FIELD(presentationId, ' . implode(',', array_map('intval', $orderedIds)) . ')');

        return $table
            ->query($query)
            ->heading('Alertas de stock mínimo')
            ->description('Productos cuyo stock total disponible en su unidad mínima es menor a 50.')
            ->emptyStateHeading('Sin alertas de stock mínimo')
            ->emptyStateDescription('Todos los productos tienen 50 o más unidades disponibles.')
            ->columns([
                Tables\Columns\TextColumn::make('product.productName')
                    ->label('Producto')
                    ->searchable()
                    ->weight(FontWeight::SemiBold),
                Tables\Columns\TextColumn::make('presentationType')
                    ->label('Unidad base')
                    ->badge()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('available_stock')
                    ->label('Stock disponible')
                    ->state(fn (ProductPresentation $record): int => $stockMap[$record->presentationId] ?? 0)
                    ->badge()
                    ->color(fn (int $state): string => $state <= 15 ? 'danger' : 'warning'),
                Tables\Columns\TextColumn::make('suggested_restock')
                    ->label('Faltante (meta 50)')
                    ->state(fn (ProductPresentation $record): string => '+' . max(0, 50 - ($stockMap[$record->presentationId] ?? 0)) . ' ' . $record->presentationType),
                Tables\Columns\TextColumn::make('severity')
                    ->label('Estado')
                    ->state(function (ProductPresentation $record) use ($stockMap): string {
                        $stock = $stockMap[$record->presentationId] ?? 0;

                        return $stock === 0 ? 'Agotado' : ($stock <= 15 ? 'Crítico' : 'Reordenar');
                    })
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Reordenar' ? 'warning' : 'danger'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('level')
                    ->label('Estado')
                    ->options([
                        'out' => 'Agotados (0)',
                        'critical' => 'Críticos (1 - 15)',
                        'reorder' => 'Por reordenar (16 - 49)',
                    ])
                    ->query(function (Builder $query, array $data) use ($stockMap): Builder {
                        $level = $data['value'] ?? null;
                        if (blank($level)) {
                            return $query;
                        }

                        $matchingIds = [];
                        foreach ($stockMap as $id => $stock) {
                            $matches = match ($level) {
                                'out' => $stock === 0,
                                'critical' => $stock >= 1 && $stock <= 15,
                                'reorder' => $stock >= 16 && $stock < 50,
                                default => true,
                            };

                            if ($matches) {
                                $matchingIds[] = $id;
                            }
                        }

                        return empty($matchingIds)
                            ? $query->whereRaw('1 = 0')
                            : $query->whereIn('presentationId', $matchingIds);
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('restock')
                    ->label('Reabastecer')
                    ->icon('heroicon-m-shopping-cart')
                    ->button()
                    ->size(ActionSize::Small)
                    ->url(fn (ProductPresentation $record): string => PurchasesResource::getUrl('create', [
                        'presentationId' => $record->presentationId,
                    ])),
            ]);
    }
}
