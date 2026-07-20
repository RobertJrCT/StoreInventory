<?php

namespace App\Filament\Resources\ProductsResource\Pages;

use App\Filament\Resources\ProductsResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateProducts extends CreateRecord
{
    protected static string $resource = ProductsResource::class;

    protected function afterCreate(): void
    {
        $data = $this->form->getRawState();

        // 1. Create the parent presentation (root)
        $currentParent = \App\Models\ProductPresentation::create([
            'productId' => $this->record->productId,
            'parentId' => null,
            'presentationType' => $data['parentPresentationType'],
            'presentationPrice' => $data['parentPresentationPrice'],
            'quantityPerParent' => null,
        ]);

        // 2. Create the child presentations in a chain (hierarchical cascade)
        if (isset($data['subPresentations']) && is_array($data['subPresentations'])) {
            foreach ($data['subPresentations'] as $sub) {
                $currentParent = \App\Models\ProductPresentation::create([
                    'productId' => $this->record->productId,
                    'parentId' => $currentParent->presentationId,
                    'presentationType' => $sub['presentationType'],
                    'presentationPrice' => $sub['presentationPrice'],
                    'quantityPerParent' => $sub['quantityPerParent'],
                ]);
            }
        }
    }
}
