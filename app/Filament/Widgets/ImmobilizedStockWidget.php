<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ProductsResource;
use App\Filament\Resources\SalesResource;
use App\Models\ProductPresentation;
use App\Models\Products;
use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Carbon\Carbon;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class ImmobilizedStockWidget extends BaseWidget
{
    use HasWidgetShield;

    protected static ?int $sort = 5;

    protected int | string | array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $leafByProduct = collect(ProductPresentation::computeAllLeafStocks())->keyBy('productId');

        return $table
            ->query(Products::immobilizedBaseQuery())
            ->defaultSort('immobilized_value', 'desc')
            ->heading('Stock inmovilizado (Baja rotación)')
            ->description('Productos con stock disponible que no registran ventas ni movimientos en el rango crítico.')
            ->emptyStateHeading('Sin stock inmovilizado')
            ->emptyStateDescription('Todos los productos con stock han tenido rotación dentro del rango seleccionado.')
            ->columns([
                Tables\Columns\TextColumn::make('productName')
                    ->label('Producto')
                    ->searchable()
                    ->weight(FontWeight::SemiBold),
                Tables\Columns\TextColumn::make('current_stock')
                    ->label('Stock actual')
                    ->state(function (Products $record) use ($leafByProduct): string {
                        $info = $leafByProduct->get($record->productId);

                        return $info
                            ? "{$info['virtualStock']} {$info['presentation']->presentationType}"
                            : '0';
                    })
                    ->badge()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('immobilized_value')
                    ->label('Valor en stock')
                    ->formatStateUsing(fn ($state): string => '$' . number_format((float) $state, 2))
                    ->sortable(),
                Tables\Columns\TextColumn::make('last_sale_at')
                    ->label('Última venta')
                    ->placeholder('Sin ventas')
                    ->formatStateUsing(fn ($state): string => $state ? Carbon::parse($state)->format('d/m/Y') : 'Sin ventas')
                    ->sortable(),
                Tables\Columns\TextColumn::make('idle_days')
                    ->label('Días sin movimiento')
                    ->state(function (Products $record): int {
                        $dates = array_filter([
                            $record->last_sale_at,
                            $record->last_purchase_at,
                            $record->created_at,
                        ]);

                        $latest = collect($dates)
                            ->map(fn ($date) => Carbon::parse($date))
                            ->sortDesc()
                            ->first();

                        return $latest ? max(0, (int) floor($latest->diffInDays(now()))) : 0;
                    })
                    ->formatStateUsing(fn (int $state): string => "{$state} días")
                    ->badge()
                    ->color(fn (int $state): string => $state >= 90 ? 'danger' : ($state >= 60 ? 'warning' : 'gray')),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('days')
                    ->label('Rango crítico')
                    ->options([
                        '30' => 'Más de 30 días',
                        '60' => 'Más de 60 días',
                        '90' => 'Más de 90 días',
                    ])
                    ->default('60')
                    ->selectablePlaceholder(false)
                    ->query(fn (Builder $query, array $data): Builder => Products::applyImmobilizedCutoff(
                        $query,
                        (int) (($data['value'] ?? null) ?: 60),
                    )),
            ])
            ->actions([
                Tables\Actions\Action::make('adjustPrice')
                    ->label('Ajustar precio')
                    ->icon('heroicon-m-tag')
                    ->color('warning')
                    ->url(fn (Products $record): string => ProductsResource::getUrl('edit', ['record' => $record])),
                Tables\Actions\Action::make('sell')
                    ->label('Vender')
                    ->icon('heroicon-m-banknotes')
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
