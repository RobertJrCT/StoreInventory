<?php

namespace App\Filament\Resources\ProductsResource\Pages;

use App\Filament\Resources\ProductsResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditProducts extends EditRecord
{
    protected static string $resource = ProductsResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // 1. Get the parent presentation (where parentId is null)
        $parent = \App\Models\ProductPresentation::where('productId', $this->record->productId)
            ->whereNull('parentId')
            ->first();
            
        if ($parent) {
            $data['parentPresentationType'] = $parent->presentationType;
            $data['parentPresentationPrice'] = $parent->presentationPrice;
            
            // 2. Traverse the children chain recursively/sequentially
            $subPresentations = [];
            $currentParentId = $parent->presentationId;
            
            while (true) {
                $child = \App\Models\ProductPresentation::where('parentId', $currentParentId)->first();
                if (!$child) {
                    break;
                }
                $subPresentations[] = [
                    'presentationType' => $child->presentationType,
                    'presentationPrice' => $child->presentationPrice,
                    'quantityPerParent' => $child->quantityPerParent,
                ];
                $currentParentId = $child->presentationId;
            }
            
            $data['subPresentations'] = $subPresentations;
        }
        
        return $data;
    }

    protected function afterSave(): void
    {
        $data = $this->form->getRawState();
        
        // 1. Update or create the parent presentation (root)
        $parent = \App\Models\ProductPresentation::updateOrCreate(
            [
                'productId' => $this->record->productId,
                'parentId' => null,
            ],
            [
                'presentationType' => $data['parentPresentationType'],
                'presentationPrice' => $data['parentPresentationPrice'],
                'quantityPerParent' => null,
            ]
        );
        
        // 2. Sync the child presentations safely in a chain
        $existingPresentations = \App\Models\ProductPresentation::where('productId', $this->record->productId)
            ->whereNotNull('parentId')
            ->get()
            ->keyBy('presentationType');
            
        $currentParentId = $parent->presentationId;
        $processedIds = [];
        
        if (isset($data['subPresentations']) && is_array($data['subPresentations'])) {
            foreach ($data['subPresentations'] as $sub) {
                $presentationType = $sub['presentationType'];
                $existing = $existingPresentations->get($presentationType);
                
                if ($existing) {
                    // Update existing (including parentId to reflect any reordering)
                    $existing->update([
                        'parentId' => $currentParentId,
                        'presentationPrice' => $sub['presentationPrice'],
                        'quantityPerParent' => $sub['quantityPerParent'],
                    ]);
                    $processedIds[] = $existing->presentationId;
                    $currentParentId = $existing->presentationId;
                } else {
                    // Create new
                    $newPresentation = \App\Models\ProductPresentation::create([
                        'productId' => $this->record->productId,
                        'parentId' => $currentParentId,
                        'presentationType' => $presentationType,
                        'presentationPrice' => $sub['presentationPrice'],
                        'quantityPerParent' => $sub['quantityPerParent'],
                    ]);
                    $processedIds[] = $newPresentation->presentationId;
                    $currentParentId = $newPresentation->presentationId;
                }
            }
        }
        
        // Delete any child presentations that were not in the submitted data
        \App\Models\ProductPresentation::where('productId', $this->record->productId)
            ->whereNotNull('parentId')
            ->whereNotIn('presentationId', $processedIds)
            ->delete();
    }
}
