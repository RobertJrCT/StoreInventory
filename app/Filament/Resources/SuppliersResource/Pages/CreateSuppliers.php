<?php

namespace App\Filament\Resources\SuppliersResource\Pages;

use App\Filament\Resources\SuppliersResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSuppliers extends CreateRecord
{
    protected static string $resource = SuppliersResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
