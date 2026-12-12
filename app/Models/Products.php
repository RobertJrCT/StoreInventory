<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Products extends Model
{
    use HasFactory;

    protected $primaryKey = 'productId';

    protected $fillable = [
        'productName',
        'productDescription',
        // 'presentationType',
        // 'priceByFormat',
    ];

    protected function casts(): array
    {
        return [
            // 'priceByFormat' => 'decimal:2',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function inventory()
    {
        return $this->hasMany(Inventory::class, 'productId');
    }

    public function childPresentations()
    {
        return $this->hasMany(ProductPresentation::class, 'productId', 'productId');
    }

    public function saleDetails()
    {
        return $this->hasMany(SaleDetails::class, 'productId');
    }

    public function purchaseDetails()
    {
        return $this->hasMany(PurchaseDetails::class, 'productId');
    }

    public function suppliers()
    {
        return $this->belongsToMany(Supplier::class, 'product_supplier', 'productId', 'supplierId')
            ->withTimestamps();
    }

    public static function immobilizedBaseQuery(): Builder
    {
        return static::query()
            ->select('products.*')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('inventory')
                    ->join('product_presentations', 'product_presentations.presentationId', '=', 'inventory.presentationId')
                    ->whereColumn('product_presentations.productId', 'products.productId')
                    ->where('inventory.currentStock', '>', 0);
            })
            ->addSelect([
                'last_sale_at' => SaleDetails::query()
                    ->selectRaw('MAX(sale_details.created_at)')
                    ->join('product_presentations', 'product_presentations.presentationId', '=', 'sale_details.presentationId')
                    ->whereColumn('product_presentations.productId', 'products.productId'),
                'last_purchase_at' => PurchaseDetails::query()
                    ->selectRaw('MAX(purchase_details.created_at)')
                    ->join('product_presentations', 'product_presentations.presentationId', '=', 'purchase_details.presentationId')
                    ->whereColumn('product_presentations.productId', 'products.productId'),
                'immobilized_value' => Inventory::query()
                    ->selectRaw('COALESCE(SUM(inventory.currentStock * COALESCE((
                        SELECT pph.price
                        FROM presentation_price_histories AS pph
                        WHERE pph.presentationId = product_presentations.presentationId
                        ORDER BY pph.priceHistoryId DESC
                        LIMIT 1
                    ), 0)), 0)')
                    ->join('product_presentations', 'product_presentations.presentationId', '=', 'inventory.presentationId')
                    ->whereColumn('product_presentations.productId', 'products.productId')
                    ->where('inventory.currentStock', '>', 0),
            ]);
    }

    public static function applyImmobilizedCutoff(Builder $query, int $days = 60): Builder
    {
        $cutoff = now()->subDays($days);

        return $query
            ->whereNotExists(function ($sub) use ($cutoff): void {
                $sub->selectRaw('1')
                    ->from('sale_details')
                    ->join('product_presentations', 'product_presentations.presentationId', '=', 'sale_details.presentationId')
                    ->whereColumn('product_presentations.productId', 'products.productId')
                    ->where('sale_details.created_at', '>', $cutoff);
            })
            ->whereNotExists(function ($sub) use ($cutoff): void {
                $sub->selectRaw('1')
                    ->from('purchase_details')
                    ->join('product_presentations', 'product_presentations.presentationId', '=', 'purchase_details.presentationId')
                    ->whereColumn('product_presentations.productId', 'products.productId')
                    ->where('purchase_details.created_at', '>', $cutoff);
            })
            ->where('products.created_at', '<=', $cutoff);
    }
}
