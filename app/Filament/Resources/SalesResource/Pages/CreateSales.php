<?php

namespace App\Filament\Resources\SalesResource\Pages;

use App\Filament\Concerns\HandlesBarcodeScanning;
use App\Filament\Resources\SalesResource;
use App\Models\ProductPresentation;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateSales extends CreateRecord
{
    use HandlesBarcodeScanning;

    protected static string $resource = SalesResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function barcodeRepeaterKey(): string
    {
        return 'sale_details';
    }

    protected function buildBarcodeLine(ProductPresentation $presentation): ?array
    {
        $stock = $presentation->virtualStock;

        if ($stock < 1) {
            Notification::make()
                ->title('Sin stock')
                ->body("{$presentation->product->productName} ({$presentation->presentationType}) no tiene stock disponible.")
                ->warning()
                ->send();

            return null;
        }

        $unitPrice = bcdiv((string) $presentation->presentationPrice, '1', 2);

        return [
            'productName' => $presentation->product->productName,
            'presentationType' => $presentation->presentationType,
            'presentationId' => $presentation->presentationId,
            'availableStock' => $stock,
            'quantity' => 1,
            'unitSalePrice' => $unitPrice,
            'subtotalSDetail' => $unitPrice,
        ];
    }

    protected function incrementBarcodeLine(string $itemKey): bool
    {
        $item = $this->data['sale_details'][$itemKey] ?? null;

        if (! $item) {
            return false;
        }

        $newQty = (int) ($item['quantity'] ?? 0) + 1;
        $availableStock = (int) ($item['availableStock'] ?? 0);

        if ($newQty > $availableStock) {
            Notification::make()
                ->title('Stock insuficiente')
                ->body("Solo hay {$availableStock} unidades disponibles para {$item['productName']} ({$item['presentationType']}).")
                ->warning()
                ->send();

            return false;
        }

        $unitPrice = floatval($item['unitSalePrice'] ?? 0);

        $this->data['sale_details'][$itemKey]['quantity'] = $newQty;
        $this->data['sale_details'][$itemKey]['subtotalSDetail'] = bcdiv((string) ($newQty * $unitPrice), '1', 2);

        return true;
    }

    protected function recalculateBarcodeTotals(): void
    {
        $total = collect($this->data['sale_details'] ?? [])->sum(
            fn ($detail) => floatval($detail['subtotalSDetail'] ?? 0)
        );

        $this->data['saleTotal'] = bcdiv((string) $total, '1', 2);
    }

    protected function afterProductCreatedFromBarcode(ProductPresentation $presentation): void
    {
        $this->addBarcodeLine($presentation);
    }
}
