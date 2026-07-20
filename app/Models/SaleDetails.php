<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaleDetails extends Model
{
    use HasFactory;

    protected $primaryKey = 'idSDetail';

    protected $fillable = [
        'saleId',
        'presentationId',
        'quantity',
        'unitSalePrice',
        'subtotalSDetail',
    ];

    protected function casts(): array
    {
        return [
            'unitSalePrice' => 'decimal:2',
            'subtotalSDetail' => 'decimal:2',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function sale()
    {
        return $this->belongsTo(Sales::class, 'saleId', 'saleId');
    }

    public function presentation()
    {
        return $this->belongsTo(ProductPresentation::class, 'presentationId', 'presentationId');
    }

    protected static function booted()
    {
        static::created(function ($detail) {
            if ($detail->presentationId) {
                $presentation = $detail->presentation;
                if ($presentation) {
                    $presentation->decreaseStock($detail->quantity);
                }
            }
        });

        static::updated(function ($detail) {
            if ($detail->presentationId) {
                if ($detail->isDirty('presentationId')) {
                    $oldPresentationId = $detail->getOriginal('presentationId');
                    $oldQty = $detail->getOriginal('quantity');
                    
                    if ($oldPresentationId) {
                        $oldInventory = Inventory::where('presentationId', $oldPresentationId)->first();
                        if ($oldInventory) {
                            $oldInventory->currentStock += $oldQty;
                            $oldInventory->save();
                        }
                    }
                    
                    $newPresentation = $detail->presentation;
                    if ($newPresentation) {
                        $newPresentation->decreaseStock($detail->quantity);
                    }
                } else {
                    $oldQty = $detail->getOriginal('quantity');
                    $difference = $detail->quantity - $oldQty;
                    
                    $presentation = $detail->presentation;
                    if ($presentation) {
                        if ($difference > 0) {
                            $presentation->decreaseStock($difference);
                        } elseif ($difference < 0) {
                            $inventory = Inventory::firstOrCreate(
                                ['presentationId' => $presentation->presentationId],
                                ['currentStock' => 0]
                            );
                            $inventory->currentStock += abs($difference);
                            $inventory->save();
                        }
                    }
                }
            }
        });

        static::deleted(function ($detail) {
            if ($detail->presentationId) {
                $inventory = Inventory::firstOrCreate(
                    ['presentationId' => $detail->presentationId],
                    ['currentStock' => 0]
                );
                $inventory->currentStock += $detail->quantity;
                $inventory->save();
            }
        });
    }
}
