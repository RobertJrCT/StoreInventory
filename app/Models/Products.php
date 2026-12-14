<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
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

    public static function applyHighRotationSelects(Builder $query, ?CarbonInterface $since = null, string $type = 'all'): Builder
    {
        $inMult = ProductPresentation::buildLeafMultiplierCaseSql('purchase_details.presentationId');
        $outMult = ProductPresentation::buildLeafMultiplierCaseSql('sale_details.presentationId');

        $inUnitsQuery = PurchaseDetails::query()
            ->selectRaw("COALESCE(SUM(purchase_details.quantity * ({$inMult})), 0)")
            ->join('product_presentations', 'product_presentations.presentationId', '=', 'purchase_details.presentationId')
            ->whereColumn('product_presentations.productId', 'products.productId')
            ->when($since, fn (Builder $sub) => $sub->where('purchase_details.created_at', '>=', $since));

        $outUnitsQuery = SaleDetails::query()
            ->selectRaw("COALESCE(SUM(sale_details.quantity * ({$outMult})), 0)")
            ->join('product_presentations', 'product_presentations.presentationId', '=', 'sale_details.presentationId')
            ->whereColumn('product_presentations.productId', 'products.productId')
            ->when($since, fn (Builder $sub) => $sub->where('sale_details.created_at', '>=', $since));

        $inCountQuery = PurchaseDetails::query()
            ->selectRaw('COUNT(DISTINCT purchase_details.purchaseId)')
            ->join('product_presentations', 'product_presentations.presentationId', '=', 'purchase_details.presentationId')
            ->whereColumn('product_presentations.productId', 'products.productId')
            ->when($since, fn (Builder $sub) => $sub->where('purchase_details.created_at', '>=', $since));

        $outCountQuery = SaleDetails::query()
            ->selectRaw('COUNT(DISTINCT sale_details.saleId)')
            ->join('product_presentations', 'product_presentations.presentationId', '=', 'sale_details.presentationId')
            ->whereColumn('product_presentations.productId', 'products.productId')
            ->when($since, fn (Builder $sub) => $sub->where('sale_details.created_at', '>=', $since));

        $inLastQuery = PurchaseDetails::query()
            ->selectRaw('MAX(purchase_details.created_at)')
            ->join('product_presentations', 'product_presentations.presentationId', '=', 'purchase_details.presentationId')
            ->whereColumn('product_presentations.productId', 'products.productId')
            ->when($since, fn (Builder $sub) => $sub->where('purchase_details.created_at', '>=', $since));

        $outLastQuery = SaleDetails::query()
            ->selectRaw('MAX(sale_details.created_at)')
            ->join('product_presentations', 'product_presentations.presentationId', '=', 'sale_details.presentationId')
            ->whereColumn('product_presentations.productId', 'products.productId')
            ->when($since, fn (Builder $sub) => $sub->where('sale_details.created_at', '>=', $since));

        $query->select('products.*')->addSelect([
            'units_in' => $type === 'out' ? DB::raw('0') : clone $inUnitsQuery,
            'units_out' => $type === 'in' ? DB::raw('0') : clone $outUnitsQuery,
            'entries_count' => $type === 'out' ? DB::raw('0') : clone $inCountQuery,
            'exits_count' => $type === 'in' ? DB::raw('0') : clone $outCountQuery,
        ]);

        if ($type === 'in') {
            return $query->addSelect([
                'total_units_moved' => clone $inUnitsQuery,
                'total_movements' => clone $inCountQuery,
                'last_movement_at' => clone $inLastQuery,
            ]);
        }

        if ($type === 'out') {
            return $query->addSelect([
                'total_units_moved' => clone $outUnitsQuery,
                'total_movements' => clone $outCountQuery,
                'last_movement_at' => clone $outLastQuery,
            ]);
        }

        $inDateClause = $since ? ' AND purchase_details.created_at >= ?' : '';
        $outDateClause = $since ? ' AND sale_details.created_at >= ?' : '';
        $dualBindings = $since ? [$since, $since] : [];

        $inUnitsSql = "SELECT COALESCE(SUM(purchase_details.quantity * ({$inMult})), 0) FROM purchase_details INNER JOIN product_presentations ON product_presentations.presentationId = purchase_details.presentationId WHERE product_presentations.productId = products.productId{$inDateClause}";
        $outUnitsSql = "SELECT COALESCE(SUM(sale_details.quantity * ({$outMult})), 0) FROM sale_details INNER JOIN product_presentations ON product_presentations.presentationId = sale_details.presentationId WHERE product_presentations.productId = products.productId{$outDateClause}";

        $inCountSql = "SELECT COUNT(DISTINCT purchase_details.purchaseId) FROM purchase_details INNER JOIN product_presentations ON product_presentations.presentationId = purchase_details.presentationId WHERE product_presentations.productId = products.productId{$inDateClause}";
        $outCountSql = "SELECT COUNT(DISTINCT sale_details.saleId) FROM sale_details INNER JOIN product_presentations ON product_presentations.presentationId = sale_details.presentationId WHERE product_presentations.productId = products.productId{$outDateClause}";

        $inLastSql = "SELECT MAX(purchase_details.created_at) FROM purchase_details INNER JOIN product_presentations ON product_presentations.presentationId = purchase_details.presentationId WHERE product_presentations.productId = products.productId{$inDateClause}";
        $outLastSql = "SELECT MAX(sale_details.created_at) FROM sale_details INNER JOIN product_presentations ON product_presentations.presentationId = sale_details.presentationId WHERE product_presentations.productId = products.productId{$outDateClause}";

        return $query
            ->selectRaw("(({$inUnitsSql}) + ({$outUnitsSql})) AS total_units_moved", $dualBindings)
            ->selectRaw("(({$inCountSql}) + ({$outCountSql})) AS total_movements", $dualBindings)
            ->selectRaw("NULLIF(GREATEST(COALESCE(({$inLastSql}), '1000-01-01 00:00:00'), COALESCE(({$outLastSql}), '1000-01-01 00:00:00')), '1000-01-01 00:00:00') AS last_movement_at", $dualBindings);
    }

    public static function applyHighRotationFilter(Builder $query, ?CarbonInterface $since = null, string $type = 'all'): Builder
    {
        return $query->where(function (Builder $outer) use ($since, $type): void {
            if ($type !== 'out') {
                $outer->whereExists(function ($sub) use ($since): void {
                    $sub->selectRaw('1')
                        ->from('purchase_details')
                        ->join('product_presentations', 'product_presentations.presentationId', '=', 'purchase_details.presentationId')
                        ->whereColumn('product_presentations.productId', 'products.productId')
                        ->when($since, fn ($q) => $q->where('purchase_details.created_at', '>=', $since));
                });
            }

            if ($type !== 'in') {
                $method = $type === 'out' ? 'whereExists' : 'orWhereExists';
                $outer->{$method}(function ($sub) use ($since): void {
                    $sub->selectRaw('1')
                        ->from('sale_details')
                        ->join('product_presentations', 'product_presentations.presentationId', '=', 'sale_details.presentationId')
                        ->whereColumn('product_presentations.productId', 'products.productId')
                        ->when($since, fn ($q) => $q->where('sale_details.created_at', '>=', $since));
                });
            }
        });
    }

    public static function highRotationBaseQuery(?CarbonInterface $since = null, string $type = 'all'): Builder
    {
        return static::applyHighRotationFilter(
            static::applyHighRotationSelects(static::query(), $since, $type),
            $since,
            $type,
        );
    }
}
