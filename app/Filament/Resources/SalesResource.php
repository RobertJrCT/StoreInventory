<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SalesResource\Pages;
use App\Filament\Resources\SalesResource\RelationManagers;
use App\Models\Products;
use App\Models\Sales;
use App\Models\Inventory;
use Filament\Forms;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class SalesResource extends Resource
{
    protected static ?string $model = Sales::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';
    // protected static ?string $navigationLabel = 'Salidas';
    // protected static ?string $pluralModelLabel = 'Salidas';
    protected static ?string $modelLabel = 'Salida';
    protected static ?int $navigationSort = 6;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('saleTotal')
                    ->prefix('$')
                    ->numeric()
                    ->default('0.00')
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
                Forms\Components\Repeater::make('sale_details')
                    ->relationship('saleDetails')
                    ->label('Detalle de venta')
                    ->schema([
                        Forms\Components\Select::make('productName')
                            ->label('Producto')
                            ->options(function () {
                                return \App\Models\Products::join('product_presentations', 'products.productId', '=', 'product_presentations.productId')
                                    ->join('inventory', 'product_presentations.presentationId', '=', 'inventory.presentationId')
                                    ->where('inventory.currentStock', '>', 0)
                                    ->select('products.productName')
                                    ->distinct()
                                    ->orderBy('productName')
                                    ->pluck('productName', 'productName');
                            })
                            ->required()
                            ->disabled(fn (string $operation): bool => $operation === 'edit')
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (callable $set) {
                                $set('presentationType', null);
                                $set('presentationId', null);
                                $set('availableStock', null);
                                $set('unitSalePrice', null);
                            })
                            ->afterStateHydrated(function (callable $set, callable $get, $record) {
                                if ($record && $record->presentation && $record->presentation->product) {
                                    $set('productName', $record->presentation->product->productName);
                                }
                            }),
                        Forms\Components\Select::make('presentationType')
                            ->options(function (callable $get) {
                                $productName = $get('productName');
                                if (!$productName) {
                                    return [];
                                }
                                
                                return \App\Models\ProductPresentation::whereIn('productId', function ($query) use ($productName) {
                                        $query->select('productId')
                                            ->from('products')
                                            ->where('productName', $productName);
                                    })
                                    ->distinct()
                                    ->orderBy('presentationType')
                                    ->pluck('presentationType', 'presentationType');
                            })
                            ->required()
                            ->live()
                            ->disabled(fn (string $operation, callable $get) => ($operation === 'edit' || !$get('productName')))
                            ->afterStateUpdated(function (callable $set, callable $get, $state) {
                                if ($state && $get('productName')) {
                                    $product = \App\Models\Products::where('productName', $get('productName'))->first();
                                    if ($product) {
                                        $presentation = \App\Models\ProductPresentation::where('productId', $product->productId)
                                            ->where('presentationType', $state)
                                            ->first();
                                        
                                        if ($presentation) {
                                            $set('presentationId', $presentation->presentationId);
                                            $set('availableStock', $presentation->virtualStock);
                                            $set('unitSalePrice', $presentation->presentationPrice);
                                        }
                                    }
                                }
                            })
                            ->afterStateHydrated(function (callable $set, callable $get, $record) {
                                if ($record && $record->presentation) {
                                    $set('presentationType', $record->presentation->presentationType);
                                }
                            }),
                        Forms\Components\Hidden::make('presentationId')
                            ->afterStateHydrated(function (callable $set, $record) {
                                if ($record) {
                                    $set('presentationId', $record->presentationId);
                                }
                            }),
                        Forms\Components\TextInput::make('availableStock')
                            ->readOnly()
                            ->hidden(fn (string $operation): bool => $operation === 'edit'),
                        Forms\Components\TextInput::make('quantity')
                            ->integer()
                            ->required()
                            ->live()
                            ->minValue(1)
                            ->maxValue(function (callable $get) {
                                return $get('availableStock') ?? 999999;
                            })
                            ->extraAttributes([
                                'inputmode' => 'numeric',
                                'onkeydown' => "if (!['Backspace','Tab','ArrowLeft','ArrowRight','Delete'].includes(event.key) && !/^[0-9]$/.test(event.key)) event.preventDefault();",
                            ])
                            ->rule(function (callable $get) {
                                return function (string $attribute, $value, \Closure $fail) use ($get) {
                                    $availableStock = $get('availableStock');
                                    if (!preg_match('/^\d+$/', (string) $value)) {
                                        $fail("La cantidad debe ser un número entero. {$value}");
                                    }
                                    if ((int) $value > $availableStock) {
                                        $fail("La cantidad no puede ser mayor al stock disponible ({$value}).");
                                    }
                                };
                            })
                            ->afterStateUpdated(function (callable $get, callable $set, $state) {
                                static::updateSubtotalAndTotal($get, $set);
                            }),
                        Forms\Components\TextInput::make('unitSalePrice')
                            ->numeric()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (callable $get, callable $set, $state) {
                                static::updateSubtotalAndTotal($get, $set);
                            }),
                        Forms\Components\TextInput::make('subtotalSDetail')
                            ->label('Subtotal')
                            ->numeric()
                            ->default('0.00')
                            ->readOnly(),
                    ])
                    ->defaultItems(1)
                    ->columns(3)
                    ->addActionLabel('Agregar producto')
                    ->afterStateUpdated(function (callable $get, callable $set) {
                        static::calculateSaleTotal($get, $set);
                    })
                    ->deleteAction(fn (Action $action) => $action->after(function (callable $get, callable $set) {
                        static::calculateSaleTotal($get, $set);
                    })),
            ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('saleTotal')
                    ->label('Monto total (S/.)')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Fecha de salida')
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
            'index' => Pages\ListSales::route('/'),
            'create' => Pages\CreateSales::route('/create'),
            'edit' => Pages\EditSales::route('/{record}/edit'),
        ];
    }

    protected static function updateSubtotalAndTotal(callable $get, callable $set): void
    {
        $quantity = floatval($get('quantity') ?? 0);
        $unitSalePrice = floatval($get('unitSalePrice') ?? 0);

        $subtotal = $quantity * $unitSalePrice;
        $truncatedSubtotal = bcdiv($subtotal, '1', 2);

        $set('subtotalSDetail', $truncatedSubtotal);

        static::calculateSaleTotal($get, $set);
    }

    protected static function calculateSaleTotal(callable $get, callable $set): void
    {
        $saleDetails = collect($get('data.sale_details', true) ?? []);

        $total = $saleDetails->sum(function ($detail) {
            return floatval($detail['subtotalSDetail'] ?? 0);
        });

        $truncatedTotal = bcdiv($total, '1', 2);

        $set('data.saleTotal', $truncatedTotal, true);
    }
}
