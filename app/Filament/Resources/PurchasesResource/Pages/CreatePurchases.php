<?php

namespace App\Filament\Resources\PurchasesResource\Pages;

use App\Filament\Concerns\HandlesBarcodeScanning;
use App\Filament\Resources\PurchasesResource;
use App\Models\ProductPresentation;
use Filament\Resources\Pages\CreateRecord;

class CreatePurchases extends CreateRecord
{
    use HandlesBarcodeScanning;

    protected static string $resource = PurchasesResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function barcodeRepeaterKey(): string
    {
        return 'purchase_details';
    }

    protected function buildBarcodeLine(ProductPresentation $presentation): ?array
    {
        $presentation->loadMissing('latestPriceHistory');
        $price = PurchasesResource::resolveSuggestedPurchasePrice($presentation);

        return [
            'productName' => $presentation->product->productName,
            'presentationId' => $presentation->presentationId,
            'supplierId' => PurchasesResource::resolveSuggestedSupplierId((int) $presentation->productId),
            'quantity' => 1,
            'unitPurchasePrice' => $price,
            'subtotalPDetail' => $price,
            'recommendedSalePrice' => $presentation->presentationPrice,
        ];
    }

    protected function incrementBarcodeLine(string $itemKey): bool
    {
        $item = $this->data['purchase_details'][$itemKey] ?? null;

        if (! $item) {
            return false;
        }

        $newQty = (int) ($item['quantity'] ?? 0) + 1;
        $unitPrice = floatval($item['unitPurchasePrice'] ?? 0);

        $this->data['purchase_details'][$itemKey]['quantity'] = $newQty;
        $this->data['purchase_details'][$itemKey]['subtotalPDetail'] = bcdiv((string) ($newQty * $unitPrice), '1', 2);

        return true;
    }

    protected function recalculateBarcodeTotals(): void
    {
        $total = collect($this->data['purchase_details'] ?? [])->sum(
            fn ($detail) => floatval($detail['subtotalPDetail'] ?? 0)
        );

        $this->data['purchaseTotal'] = bcdiv((string) $total, '1', 2);
    }

    protected function afterProductCreatedFromBarcode(ProductPresentation $presentation): void
    {
        $this->addBarcodeLine($presentation);
    }
}
