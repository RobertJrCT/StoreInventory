<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\PurchasesResource;
use App\Filament\Resources\SalesResource;
use App\Models\ProductPresentation;
use App\Models\Products;
use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class HighRotationProductsWidget extends BaseWidget
{
    use HasWidgetShield;

    protected static ?int $sort = 6;

    protected int | string | array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $leafByProduct = collect(ProductPresentation::computeAllLeafStocks())->keyBy('productId');

        return $table
            ->query(Products::applyHighRotationSelects(Products::query()))
            ->defaultSort('total_units_moved', 'desc')
            ->heading('Productos con mayor rotación')
            ->description('Ranking de productos con mayor movimiento de entradas y salidas expresado en su unidad mínima.')
            ->emptyStateHeading('Sin movimientos registrados')
            ->emptyStateDescription('No se encontraron entradas ni salidas registradas para los filtros seleccionados.')
            ->columns([
                Tables\Columns\TextColumn::make('rank')
                    ->label('#')
                    ->rowIndex()
                    ->badge()
                    ->color('primary'),
                Tables\Columns\TextColumn::make('productName')
                    ->label('Producto')
                    ->searchable()
                    ->weight(FontWeight::SemiBold),
                Tables\Columns\TextColumn::make('units_in')
                    ->label('Entradas')
                    ->sortable()
                    ->badge()
                    ->color('info')
                    ->icon('heroicon-m-arrow-down-tray')
                    ->formatStateUsing(function ($state, Products $record) use ($leafByProduct): string {
                        $qty = number_format((int) $state);
                        $info = $leafByProduct->get($record->productId);

                        return $info
                            ? "{$qty} {$info['presentation']->presentationType}"
                            : $qty;
                    }),
                Tables\Columns\TextColumn::make('units_out')
                    ->label('Salidas')
                    ->sortable()
                    ->badge()
                    ->color('success')
                    ->icon('heroicon-m-arrow-up-tray')
                    ->formatStateUsing(function ($state, Products $record) use ($leafByProduct): string {
                        $qty = number_format((int) $state);
                        $info = $leafByProduct->get($record->productId);

                        return $info
                            ? "{$qty} {$info['presentation']->presentationType}"
                            : $qty;
                    }),
                Tables\Columns\TextColumn::make('total_units_moved')
                    ->label('Total movilizado')
                    ->sortable()
                    ->badge()
                    ->color('primary')
                    ->formatStateUsing(function ($state, Products $record) use ($leafByProduct): string {
                        $qty = number_format((int) $state);
                        $info = $leafByProduct->get($record->productId);

                        return $info
                            ? "{$qty} {$info['presentation']->presentationType}"
                            : $qty;
                    }),
                Tables\Columns\TextColumn::make('total_movements')
                    ->label('Movimientos')
                    ->sortable()
                    ->formatStateUsing(function ($state, Products $record): string {
                        $total = (int) $state;
                        $entries = (int) ($record->entries_count ?? 0);
                        $exits = (int) ($record->exits_count ?? 0);

                        return "{$total} ({$entries} ent. / {$exits} sal.)";
                    }),
                Tables\Columns\TextColumn::make('current_stock')
                    ->label('Stock actual')
                    ->state(function (Products $record) use ($leafByProduct): string {
                        $info = $leafByProduct->get($record->productId);

                        return $info
                            ? "{$info['virtualStock']} {$info['presentation']->presentationType}"
                            : '0';
                    })
                    ->badge()
                    ->color(function (Products $record) use ($leafByProduct): string {
                        $info = $leafByProduct->get($record->productId);
                        $stock = $info['virtualStock'] ?? 0;

                        return $stock === 0 ? 'danger' : ($stock < 50 ? 'warning' : 'gray');
                    }),
                Tables\Columns\TextColumn::make('last_movement_at')
                    ->label('Último movimiento')
                    ->sortable()
                    ->formatStateUsing(fn ($state): string => $state ? Carbon::parse($state)->format('d/m/Y') : 'Sin movimientos'),
            ])
            ->filters([
                Tables\Filters\Filter::make('rotation')
                    ->form([
                        Forms\Components\Select::make('period')
                            ->label('Periodo')
                            ->options([
                                'today' => 'Hoy',
                                '7' => 'Últimos 7 días',
                                '30' => 'Últimos 30 días',
                                '90' => 'Últimos 90 días',
                                'all' => 'Todo el historial',
                            ])
                            ->default('all')
                            ->selectablePlaceholder(false),
                        Forms\Components\Select::make('type')
                            ->label('Tipo de movimiento')
                            ->options([
                                'all' => 'Entradas y salidas',
                                'in' => 'Solo entradas',
                                'out' => 'Solo salidas',
                            ])
                            ->default('all')
                            ->selectablePlaceholder(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $period = $data['period'] ?? 'all';
                        $type = $data['type'] ?? 'all';

                        $since = match ($period) {
                            'today' => now(config('app.timezone') === 'UTC' ? 'America/Lima' : config('app.timezone'))
                                ->startOfDay()
                                ->setTimezone(config('app.timezone')),
                            '7', '30', '90' => now()->subDays((int) $period),
                            default => null,
                        };

                        return Products::applyHighRotationFilter(
                            Products::applyHighRotationSelects($query, $since, $type),
                            $since,
                            $type,
                        );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        $periodLabels = [
                            'today' => 'Hoy',
                            '7' => 'Últimos 7 días',
                            '30' => 'Últimos 30 días',
                            '90' => 'Últimos 90 días',
                        ];

                        if (isset($data['period'], $periodLabels[$data['period']])) {
                            $indicators['period'] = 'Periodo: ' . $periodLabels[$data['period']];
                        }

                        $typeLabels = [
                            'in' => 'Solo entradas',
                            'out' => 'Solo salidas',
                        ];

                        if (isset($data['type'], $typeLabels[$data['type']])) {
                            $indicators['type'] = 'Tipo: ' . $typeLabels[$data['type']];
                        }

                        return $indicators;
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('restock')
                    ->label('Registrar entrada')
                    ->icon('heroicon-m-arrow-down-tray')
                    ->color('info')
                    ->url(function (Products $record) use ($leafByProduct): string {
                        $info = $leafByProduct->get($record->productId);

                        return PurchasesResource::getUrl(
                            'create',
                            $info ? ['presentationId' => $info['presentation']->presentationId] : [],
                        );
                    }),
                Tables\Actions\Action::make('sell')
                    ->label('Registrar salida')
                    ->icon('heroicon-m-arrow-up-tray')
                    ->color('primary')
                    ->url(function (Products $record) use ($leafByProduct): string {
                        $info = $leafByProduct->get($record->productId);

                        return SalesResource::getUrl(
                            'create',
                            $info ? ['presentationId' => $info['presentation']->presentationId] : [],
                        );
                    }),
            ]);
    }
}
