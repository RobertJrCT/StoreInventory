<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseDetails extends Model
{
    use HasFactory;

    protected $primaryKey = 'idPDetail';

    protected $fillable = [
        'purchaseId',
        'presentationId',
        'supplierId',
        'quantity',
        'unitPurchasePrice',
        'subtotalPDetail',
        'recommendedSalePrice',
    ];

    protected function casts(): array
    {
        return [
            'unitPurchasePrice' => 'decimal:2',
            'subtotalPDetail' => 'decimal:2',
            'recommendedSalePrice' => 'decimal:2',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function purchase()
    {
        return $this->belongsTo(Purchases::class, 'purchaseId', 'purchaseId');
    }

    public function presentation()
    {
        return $this->belongsTo(ProductPresentation::class, 'presentationId', 'presentationId');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplierId', 'supplierId');
    }

    protected static function booted()
    {
        static::created(function ($detail) {
            // Update recommended sale price of the presentation if it is > 0
            $presentation = $detail->presentation;
            if ($presentation && $detail->recommendedSalePrice > 0) {
                $presentation->recordPrice($detail->recommendedSalePrice, 'purchase', (int) $detail->idPDetail);
            }

            if ($presentation && $detail->supplierId) {
                $presentation->product?->suppliers()->syncWithoutDetaching([(int) $detail->supplierId]);
            }

            // Update inventory stock
            if ($detail->presentationId) {
                $inventory = Inventory::firstOrCreate(
                    ['presentationId' => $detail->presentationId],
                    ['currentStock' => 0]
                );
                $inventory->currentStock += $detail->quantity;
                $inventory->save();
            }
        });

        static::updated(function ($detail) {
            // Update recommended sale price of the presentation if it is > 0
            $presentation = $detail->presentation;
            if ($presentation && $detail->recommendedSalePrice > 0) {
                $presentation->recordPrice($detail->recommendedSalePrice, 'purchase', (int) $detail->idPDetail);
            }

            if ($presentation && $detail->supplierId) {
                $presentation->product?->suppliers()->syncWithoutDetaching([(int) $detail->supplierId]);
            }

            // Update inventory stock based on difference
            if ($detail->presentationId) {
                if ($detail->isDirty('presentationId')) {
                    $oldPresentationId = $detail->getOriginal('presentationId');
                    $oldQty = $detail->getOriginal('quantity');
                    
                    if ($oldPresentationId) {
                        $oldInventory = Inventory::where('presentationId', $oldPresentationId)->first();
                        if ($oldInventory) {
                            $oldInventory->currentStock -= $oldQty;
                            if ($oldInventory->currentStock < 0) {
                                $oldInventory->currentStock = 0;
                            }
                            $oldInventory->save();
                        }
                    }
                    
                    $newInventory = Inventory::firstOrCreate(
                        ['presentationId' => $detail->presentationId],
                        ['currentStock' => 0]
                    );
                    $newInventory->currentStock += $detail->quantity;
                    $newInventory->save();
                } else {
                    $oldQty = $detail->getOriginal('quantity');
                    $difference = $detail->quantity - $oldQty;
                    
                    $inventory = Inventory::firstOrCreate(
                        ['presentationId' => $detail->presentationId],
                        ['currentStock' => 0]
                    );
                    $inventory->currentStock += $difference;
                    if ($inventory->currentStock < 0) {
                        $inventory->currentStock = 0;
                    }
                    $inventory->save();
                }
            }
        });

        static::deleted(function ($detail) {
            if ($detail->presentationId) {
                $inventory = Inventory::where('presentationId', $detail->presentationId)->first();
                if ($inventory) {
                    $inventory->currentStock -= $detail->quantity;
                    if ($inventory->currentStock < 0) {
                        $inventory->currentStock = 0;
                    }
                    $inventory->save();
                }
            }
        });
    }
}
