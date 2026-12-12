<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductsResource\Pages;
use App\Filament\Resources\ProductsResource\RelationManagers;
use App\Models\Products;
use Filament\Forms;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ProductsResource extends Resource
{
    protected static ?string $model = Products::class;

    protected static ?string $navigationIcon = 'heroicon-o-cube';
    // protected static ?string $navigationLabel = 'Productos';
    // protected static ?string $pluralModelLabel = 'Productos';
    protected static ?string $modelLabel = 'Producto';
    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Información del producto')
                    ->schema([
                        Forms\Components\TextInput::make('productName')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('productDescription')
                            ->label('Descripción')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Select::make('suppliers')
                            ->label('Suppliers')
                            ->relationship('suppliers', 'supplierName')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->createOptionForm([
                                Forms\Components\TextInput::make('supplierName')
                                    ->label('Supplier name')
                                    ->required()
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('supplierPhone')
                                    ->label('Supplier phone')
                                    ->tel()
                                    ->maxLength(50),
                            ])
                            ->columnSpanFull(),
                    ])->columns(2),
                Section::make('Presentación y precio')
                    ->schema([
                        Forms\Components\TextInput::make('parentPresentationType')
                            ->label('Nombre de presentación padre')
                            ->maxLength(255)
                            ->required(),
                        Forms\Components\TextInput::make('parentPresentationPrice')
                            ->label('Precio de presentación padre')
                            ->prefix('$')
                            ->numeric()
                            ->required(),
                        Forms\Components\TextInput::make('parentBarcode')
                            ->label('Código de barras')
                            ->prefixIcon('heroicon-o-qr-code')
                            ->maxLength(64)
                            ->rule(static::barcodeUniqueRule())
                            ->rule(function (callable $get) {
                                return function (string $attribute, $value, \Closure $fail) use ($get) {
                                    if (blank($value)) {
                                        return;
                                    }
                                    $normalized = trim((string) $value);
                                    $subs = collect($get('subPresentations') ?? []);
                                    $duplicateInSub = $subs->contains(function ($sub) use ($normalized) {
                                        return filled($sub['barcode'] ?? null) && trim((string) $sub['barcode']) === $normalized;
                                    });
                                    if ($duplicateInSub) {
                                        $fail('El código se repite en otra presentación de este producto.');
                                    }
                                };
                            }),
                        Repeater::make('subPresentations')
                            ->schema([
                                Forms\Components\TextInput::make('presentationType')
                                    ->label('Nombre de presentación')
                                    ->required()
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('barcode')
                                    ->label('Código de presentación')
                                    ->maxLength(64)
                                    ->distinct()
                                    ->rule(static::barcodeUniqueRule()),
                                Forms\Components\TextInput::make('presentationPrice')
                                    ->label('Precio de venta de la presentación')
                                    ->required()
                                    ->numeric(),
                                Forms\Components\TextInput::make('quantityPerParent')
                                    ->label('Cantidad por presentación padre')
                                    ->required()
                                    ->numeric()
                                    ->minValue(1)
                                    ->extraAttributes([
                                        'inputmode' => 'numeric',
                                        'onkeydown' => "if (!['Backspace','Tab','ArrowLeft','ArrowRight','Delete'].includes(event.key) && !/^[0-9]$/.test(event.key)) event.preventDefault();",
                                    ]),
                            ])
                            ->columns(4)
                            ->label('Subpresentaciones (Opcional)')
                            ->defaultItems(0)
                            ->reorderable()
                            ->itemLabel(fn (array $state): ?string => $state['presentationType'] ?? 'Nueva presentación')
                            ->addActionLabel('Agregar subpresentación')
                            ->columnSpanFull()
                    ])->columns(3),


                /* Forms\Components\TextInput::make('productName')
                    ->required()
                    ->maxLength(255),
                Forms\Components\TextInput::make('productDescription')
                    ->required()
                    ->maxLength(255),

                Repeater::make('Subpresentaciones (Opcional)')
                    ->relationship('childPresentations')
                    ->schema([
                        Forms\Components\TextInput::make('presentationType')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('presentationPrice')
                            ->required()
                            ->numeric(),
                        Forms\Components\TextInput::make('quantityPerParent')
                            ->required()
                            ->numeric()
                            ->minValue(1)
                            ->extraAttributes([
                                'inputmode' => 'numeric',
                                'onkeydown' => "if (!['Backspace','Tab','ArrowLeft','ArrowRight','Delete'].includes(event.key) && !/^[0-9]$/.test(event.key)) event.preventDefault();",
                            ]),
                    ])
                    ->columns(3)
                    ->defaultItems(0)
                    ->reorderableWithDragAndDrop(true)
                    ->itemLabel(fn (array $state): ?string => $state['presentationType'] ?? 'Nueva presentación')
                    ->addActionLabel('Agregar presentación y precio'), */
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('productName')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('productDescription')
                    ->label('Descripción')
                    ->searchable(),
                Tables\Columns\TextColumn::make('childPresentations.barcode')
                    ->label('Código')
                    ->badge()
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('suppliers.supplierName')
                    ->label('Suppliers')
                    ->badge()
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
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
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProducts::route('/create'),
            'edit' => Pages\EditProducts::route('/{record}/edit'),
        ];
    }

    protected static function barcodeUniqueRule(): \Closure
    {
        return fn ($livewire) => function (string $attribute, $value, \Closure $fail) use ($livewire) {
            if (blank($value)) {
                return;
            }
            $query = \App\Models\ProductPresentation::where('barcode', trim((string) $value));
            if ($livewire->record ?? null) {
                $query->where('productId', '!=', $livewire->record->productId);
            }
            if ($query->exists()) {
                $fail('Este código de barras ya está asignado a otro producto.');
            }
        };
    }
}
