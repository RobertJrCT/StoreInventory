<?php

namespace App\Filament\Resources\PurchasesResource\Pages;

use App\Filament\Resources\PurchasesResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;
use App\Models\Products;
use App\Models\Inventory;

class CreatePurchases extends CreateRecord
{
    protected static string $resource = PurchasesResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
