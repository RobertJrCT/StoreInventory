<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SuppliersResource\Pages;
use App\Models\Supplier;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class SuppliersResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $pluralModelLabel = 'Proveedores';
    protected static ?string $modelLabel = 'Proveedor';
    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('supplierName')
                    ->label('Nombre de proveedor')
                    ->required()
                    ->maxLength(255),
                Forms\Components\TextInput::make('supplierPhone')
                    ->label('Teléfono de proveedor')
                    ->tel()
                    ->maxLength(50),
                Forms\Components\Select::make('products')
                    ->label('Productos')
                    ->relationship('products', 'productName')
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('supplierName')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('supplierPhone')
                    ->label('Teléfono')
                    ->searchable()
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('products.productName')
                    ->label('Productos')
                    ->badge()
                    ->searchable(),
                Tables\Columns\TextColumn::make('purchase_details_count')
                    ->counts('purchaseDetails')
                    ->label('Número de compras')
                    ->sortable(),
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
                Tables\Actions\DeleteAction::make()
                    ->before(function (Tables\Actions\DeleteAction $action, Supplier $record): void {
                        if ($record->purchaseDetails()->exists()) {
                            Notification::make()
                                ->title('No se puede eliminar')
                                ->body('Este proveedor tiene compras registradas.')
                                ->danger()
                                ->send();

                            $action->cancel();
                        }
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->before(function (Tables\Actions\DeleteBulkAction $action, Collection $records): void {
                            $hasPurchases = $records->contains(
                                fn (Supplier $record): bool => $record->purchaseDetails()->exists()
                            );

                            if ($hasPurchases) {
                                Notification::make()
                                    ->title('No se puede eliminar')
                                    ->body('Uno o más proveedores seleccionados tienen compras registradas.')
                                    ->danger()
                                    ->send();

                                $action->cancel();
                            }
                        }),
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
            'index' => Pages\ListSuppliers::route('/'),
            'create' => Pages\CreateSuppliers::route('/create'),
            'edit' => Pages\EditSuppliers::route('/{record}/edit'),
        ];
    }
}
