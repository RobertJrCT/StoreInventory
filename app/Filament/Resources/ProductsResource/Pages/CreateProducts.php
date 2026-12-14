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
            'barcode' => filled($data['parentBarcode'] ?? null) ? trim((string) $data['parentBarcode']) : null,
            'quantityPerParent' => null,
        ]);
        $currentParent->recordPrice($data['parentPresentationPrice'], 'initial');

        // 2. Create the child presentations in a chain (hierarchical cascade)
        if (isset($data['subPresentations']) && is_array($data['subPresentations'])) {
            foreach ($data['subPresentations'] as $sub) {
                $currentParent = \App\Models\ProductPresentation::create([
                    'productId' => $this->record->productId,
                    'parentId' => $currentParent->presentationId,
                    'presentationType' => $sub['presentationType'],
                    'barcode' => filled($sub['barcode'] ?? null) ? trim((string) $sub['barcode']) : null,
                    'quantityPerParent' => $sub['quantityPerParent'],
                ]);
                $currentParent->recordPrice($sub['presentationPrice'], 'initial');
            }
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
