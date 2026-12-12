<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PurchasesResource\Pages;
use App\Filament\Resources\PurchasesResource\RelationManagers;
use App\Models\ProductPresentation;
use App\Models\Products;
use App\Models\PurchaseDetails;
use App\Models\Purchases;
use App\Models\Supplier;
use Filament\Forms;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class PurchasesResource extends Resource
{
    protected static ?string $model = Purchases::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-down-tray';
    // protected static ?string $navigationLabel = 'Entradas';
    // protected static ?string $pluralModelLabel = 'Entradas';
    protected static ?string $modelLabel = 'Entrada';
    protected static ?int $navigationSort = 5;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('purchaseTotal')
                    ->prefix('$')
                    ->numeric()
                    ->default('0.00')
                    // ->disabled()
                    // ->dehydrated() // Guarda el valor del campo aunque este esté deshabilitado
                    ->readOnly(),
                Forms\Components\TextInput::make('barcodeScan')
                    ->label('Escanear código de barras')
                    ->placeholder('Escanea o escribe el código y presiona Enter')
                    ->prefixIcon('heroicon-o-qr-code')
                    ->dehydrated(false)
                    ->autofocus()
                    ->visibleOn('create')
                    ->extraInputAttributes([
                        'x-on:keydown.enter.prevent' => '$wire.handleBarcodeScan($event.target.value); $event.target.value = \'\'',
                        'x-on:barcode-scan-done.window' => '$nextTick(() => $el.focus())',
                        'autocomplete' => 'off',
                    ]),
                Forms\Components\Repeater::make('purchase_details')
                    ->label('Detalle de compra')
                    ->relationship('purchaseDetails')
                    ->schema([
                        Forms\Components\Select::make('productName')
                            ->label('Producto')
                            ->options(fn () => \App\Models\Products::pluck('productName', 'productName'))
                            ->required()
                            ->searchable()
                            ->dehydrated(false)
                            ->live()
                            ->afterStateUpdated(function (callable $get, callable $set, $state) {
                                $set('presentationId', null);
                                $set('unitPurchasePrice', null);
                                $set('recommendedSalePrice', null);

                                $product = $state ? Products::where('productName', $state)->first() : null;
                                $set('supplierId', $product ? static::resolveSuggestedSupplierId((int) $product->productId) : null);

                                static::updateSubtotalAndTotal($get, $set);
                            })
                            ->afterStateHydrated(function (callable $set, callable $get, $record) {
                                if ($record && $record->presentation && $record->presentation->product) {
                                    $set('productName', $record->presentation->product->productName);
                                }
                            }),
                        Forms\Components\Select::make('presentationId')
                            ->label('Presentación')
                            ->options(function (callable $get) {
                                $productName = $get('productName');
                                if (!$productName) {
                                    return [];
                                }
                                
                                return \App\Models\ProductPresentation::join('products', 'product_presentations.productId', '=', 'products.productId')
                                    ->where('products.productName', $productName)
                                    ->orderBy('product_presentations.presentationType')
                                    ->pluck('product_presentations.presentationType', 'product_presentations.presentationId');
                            })
                            ->required()
                            ->live()
                            ->disabled(fn (callable $get) => !$get('productName'))
                            ->afterStateUpdated(function (callable $get, callable $set, $state) {
                                if (! $state) {
                                    $set('unitPurchasePrice', null);
                                    $set('recommendedSalePrice', null);
                                    static::updateSubtotalAndTotal($get, $set);

                                    return;
                                }

                                $presentation = ProductPresentation::with('latestPriceHistory')->find($state);
                                if ($presentation) {
                                    $set('unitPurchasePrice', static::resolveSuggestedPurchasePrice($presentation));
                                    $set('recommendedSalePrice', $presentation->presentationPrice);
                                    static::updateSubtotalAndTotal($get, $set);
                                }
                            }),
                        Forms\Components\Select::make('supplierId')
                            ->label('Supplier')
                            ->options(function (callable $get): array {
                                $productName = $get('productName');
                                $currentSupplierId = $get('supplierId');

                                if (! $productName && ! $currentSupplierId) {
                                    return [];
                                }

                                return Supplier::query()
                                    ->where(function (Builder $query) use ($productName, $currentSupplierId): void {
                                        if ($productName) {
                                            $query->whereHas('products', function (Builder $q) use ($productName): void {
                                                $q->where('products.productName', $productName);
                                            });
                                        }
                                        if ($currentSupplierId) {
                                            $query->orWhere('suppliers.supplierId', (int) $currentSupplierId);
                                        }
                                    })
                                    ->orderBy('supplierName')
                                    ->pluck('supplierName', 'supplierId')
                                    ->all();
                            })
                            ->required()
                            ->searchable()
                            ->preload()
                            ->disabled(fn (callable $get): bool => ! $get('productName'))
                            ->createOptionModalHeading('Agregar o asociar proveedor')
                            ->createOptionAction(fn (Action $action): Action => $action
                                ->modalSubmitActionLabel('Guardar')
                                ->modalCancelActionLabel('Cancelar')
                            )
                            ->createOptionForm(function (callable $get): array {
                                $productName = $get('productName');

                                return [
                                    Forms\Components\Radio::make('mode')
                                        ->label('¿Qué deseas hacer?')
                                        ->options([
                                            'new' => 'Crear un proveedor nuevo y asociarlo a este producto',
                                            'existing' => 'Asociar un proveedor existente a este producto',
                                        ])
                                        ->default('new')
                                        ->required()
                                        ->live(),
                                    Forms\Components\TextInput::make('supplierName')
                                        ->label('Supplier name')
                                        ->required(fn (Forms\Get $formGet): bool => $formGet('mode') === 'new')
                                        ->maxLength(255)
                                        ->visible(fn (Forms\Get $formGet): bool => $formGet('mode') === 'new'),
                                    Forms\Components\TextInput::make('supplierPhone')
                                        ->label('Supplier phone')
                                        ->tel()
                                        ->maxLength(50)
                                        ->visible(fn (Forms\Get $formGet): bool => $formGet('mode') === 'new'),
                                    Forms\Components\Select::make('existingSupplierId')
                                        ->label('Supplier')
                                        ->options(fn () => Supplier::query()
                                            ->when($productName, function (Builder $query) use ($productName): void {
                                                $query->whereDoesntHave('products', function (Builder $q) use ($productName): void {
                                                    $q->where('products.productName', $productName);
                                                });
                                            })
                                            ->orderBy('supplierName')
                                            ->pluck('supplierName', 'supplierId')
                                            ->all())
                                        ->searchable()
                                        ->preload()
                                        ->required(fn (Forms\Get $formGet): bool => $formGet('mode') === 'existing')
                                        ->helperText('Solo se listan proveedores que aún no están asociados a este producto.')
                                        ->visible(fn (Forms\Get $formGet): bool => $formGet('mode') === 'existing'),
                                ];
                            })
                            ->createOptionUsing(function (array $data, callable $get): int {
                                if (($data['mode'] ?? 'new') === 'existing') {
                                    $supplier = Supplier::findOrFail((int) $data['existingSupplierId']);
                                } else {
                                    $supplier = Supplier::create([
                                        'supplierName' => trim((string) $data['supplierName']),
                                        'supplierPhone' => filled($data['supplierPhone'] ?? null) ? trim((string) $data['supplierPhone']) : null,
                                    ]);
                                }

                                $productName = $get('productName');
                                if ($productName) {
                                    $product = Products::where('productName', $productName)->first();
                                    $product?->suppliers()->syncWithoutDetaching([$supplier->supplierId]);
                                }

                                return (int) $supplier->supplierId;
                            }),
                        Forms\Components\TextInput::make('quantity')
                            ->integer()
                            ->required()
                            ->minValue(1)
                            ->extraAttributes([
                                'inputmode' => 'numeric',
                                'onkeydown' => "if (!['Backspace','Tab','ArrowLeft','ArrowRight','Delete'].includes(event.key) && !/^[0-9]$/.test(event.key)) event.preventDefault();",
                            ])
                            ->live()
                            ->afterStateUpdated(function (callable $get, callable $set, $state) {
                                static::updateSubtotalAndTotal($get, $set);
                            }),
                        Forms\Components\TextInput::make('unitPurchasePrice')
                            ->numeric()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (callable $get, callable $set, $state) {
                                static::updateSubtotalAndTotal($get, $set);
                            }),
                        Forms\Components\TextInput::make('subtotalPDetail')
                            ->label('Subtotal')
                            ->numeric()
                            ->default('0.00')
                            ->readOnly(),
                        Forms\Components\TextInput::make('recommendedSalePrice')
                            ->numeric(),
                    ])
                    ->defaultItems(1)
                    ->columns(4)
                    // ->createItemButtonLabel('Agregar producto')
                    ->addActionLabel('Agregar producto')
                    ->afterStateUpdated(function (callable $get, callable $set) {
                        static::calculatePurchaseTotal($get, $set);
                    })
                    ->deleteAction(fn (Action $action) => $action->after(function (callable $get, callable $set) {
                        static::calculatePurchaseTotal($get, $set);
                    })),
            ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('purchaseTotal')
                    ->label('Monto Total (S/.)')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Fecha de entrada')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: false),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchases::route('/'),
            'create' => Pages\CreatePurchases::route('/create'),
            'edit' => Pages\EditPurchases::route('/{record}/edit'),
        ];
    }

    public static function resolveSuggestedSupplierId(int $productId): ?int
    {
        $lastSupplierId = PurchaseDetails::query()
            ->join('product_presentations', 'product_presentations.presentationId', '=', 'purchase_details.presentationId')
            ->join('product_supplier', function ($join) use ($productId): void {
                $join->on('product_supplier.supplierId', '=', 'purchase_details.supplierId')
                    ->where('product_supplier.productId', '=', $productId);
            })
            ->where('product_presentations.productId', $productId)
            ->orderByDesc('purchase_details.idPDetail')
            ->value('purchase_details.supplierId');

        if ($lastSupplierId) {
            return (int) $lastSupplierId;
        }

        $product = Products::find($productId);
        if (! $product) {
            return null;
        }

        $supplierIds = $product->suppliers()->pluck('suppliers.supplierId');

        return $supplierIds->count() === 1 ? (int) $supplierIds->first() : null;
    }

    public static function resolveSuggestedPurchasePrice(ProductPresentation $target): string
    {
        $directPrice = PurchaseDetails::where('presentationId', $target->presentationId)
            ->orderByDesc('idPDetail')
            ->value('unitPurchasePrice');

        if ($directPrice !== null) {
            return number_format((float) $directPrice, 2, '.', '');
        }

        $presentations = ProductPresentation::where('productId', $target->productId)
            ->get()
            ->keyBy('presentationId');

        if ($presentations->isEmpty()) {
            return '0.00';
        }

        $latestProductPurchase = PurchaseDetails::whereIn('presentationId', $presentations->keys())
            ->orderByDesc('idPDetail')
            ->first();

        if (! $latestProductPurchase) {
            return '0.00';
        }

        $unitsPerRoot = function (int $presentationId) use ($presentations): ?float {
            $factor = 1.0;
            $visited = [];
            $current = $presentations->get($presentationId);

            while ($current && $current->parentId !== null) {
                if (isset($visited[$current->presentationId])) {
                    return null;
                }
                $visited[$current->presentationId] = true;

                $qty = (int) ($current->quantityPerParent ?? 0);
                if ($qty <= 0) {
                    return null;
                }

                $factor *= $qty;
                $current = $presentations->get($current->parentId);
            }

            return $current ? $factor : null;
        };

        $sourceFactor = $unitsPerRoot((int) $latestProductPurchase->presentationId);
        $targetFactor = $unitsPerRoot((int) $target->presentationId);

        if (! $sourceFactor || ! $targetFactor) {
            return '0.00';
        }

        $equivalent = ((float) $latestProductPurchase->unitPurchasePrice * $sourceFactor) / $targetFactor;

        return number_format(round($equivalent, 2), 2, '.', '');
    }

    protected static function updateSubtotalAndTotal(callable $get, callable $set): void
    {
        $quantity = floatval($get('quantity') ?? 0);
        $unitPurchasePrice = floatval($get('unitPurchasePrice') ?? 0);

        $subtotal = $quantity * $unitPurchasePrice;
        $truncatedSubtotal = bcdiv($subtotal, '1', 2);

        $set('subtotalPDetail', $truncatedSubtotal);

        static::calculatePurchaseTotal($get, $set);
    }

    protected static function calculatePurchaseTotal(callable $get, callable $set): void
    {
        $purchaseDetails = collect($get('data.purchase_details', true) ?? []);

        $total = $purchaseDetails->sum(function ($detail) {
            return floatval($detail['subtotalPDetail'] ?? 0);
        });

        $truncatedTotal = bcdiv($total, '1', 2);

        $set('data.purchaseTotal', $truncatedTotal, true);
    }
}
