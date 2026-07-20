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

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Información del producto')
                    ->schema([
                        Forms\Components\TextInput::make('productName')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('productDescription')
                            ->required()
                            ->maxLength(255),
                    ])->columns(2),
                Section::make('Presentación y precio')
                    ->schema([
                        Forms\Components\TextInput::make('parentPresentationType')
                            ->maxLength(255)
                            ->required(),
                        Forms\Components\TextInput::make('parentPresentationPrice')
                            ->prefix('$')
                            ->numeric()
                            ->required(),
                        Repeater::make('subPresentations')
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
                            ->reorderable()
                            ->itemLabel(fn (array $state): ?string => $state['presentationType'] ?? 'Nueva presentación')
                            ->addActionLabel('Agregar subpresentación')
                            ->columnSpanFull()
                    ])->columns(2),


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
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('productDescription')
                    ->searchable(),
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
}
