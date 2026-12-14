<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProductPresentation extends Model
{
    use HasFactory;

    protected $primaryKey = 'presentationId';

    protected $fillable = [
        'productId',
        'parentId',
        'presentationType',
        'barcode',
        'quantityPerParent',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function priceHistories()
    {
        return $this->hasMany(PresentationPriceHistory::class, 'presentationId', 'presentationId')
            ->orderByDesc('priceHistoryId');
    }

    public function latestPriceHistory()
    {
        return $this->hasOne(PresentationPriceHistory::class, 'presentationId', 'presentationId')
            ->latestOfMany('priceHistoryId');
    }

    public function getPresentationPriceAttribute(): string
    {
        $latest = $this->relationLoaded('latestPriceHistory')
            ? $this->getRelation('latestPriceHistory')
            : $this->latestPriceHistory()->first();

        return $latest ? number_format((float) $latest->price, 2, '.', '') : '0.00';
    }

    public function recordPrice(float | string | null $newPrice, string $source = 'manual', ?int $idPDetail = null): ?PresentationPriceHistory
    {
        if ($newPrice === null || $newPrice === '') {
            return null;
        }

        $formattedNew = number_format((float) $newPrice, 2, '.', '');
        $latest = $this->latestPriceHistory()->first();

        if ($latest && bccomp((string) $latest->price, $formattedNew, 2) === 0) {
            return null;
        }

        $history = PresentationPriceHistory::create([
            'presentationId' => $this->presentationId,
            'price' => $formattedNew,
            'source' => $source,
            'idPDetail' => $idPDetail,
        ]);

        $this->unsetRelation('latestPriceHistory');

        return $history;
    }

    // Relación: una presentación pertenece a un producto
    public function product()
    {
        return $this->belongsTo(Products::class, 'productId', 'productId');
    }

    // Relación: una presentación puede tener una presentación padre
    public function parent()
    {
        return $this->belongsTo(ProductPresentation::class, 'parentId', 'presentationId');
    }

    // Relación: una presentación puede tener muchas presentaciones hijas
    public function childPresentations()
    {
        return $this->hasMany(ProductPresentation::class, 'parentId', 'presentationId');
    }

    // Relación: una presentación tiene un registro de inventario físico propio
    public function inventory()
    {
        return $this->hasOne(Inventory::class, 'presentationId', 'presentationId');
    }

    /**
     * Calcula recursivamente el stock virtual total sumando el stock de los padres.
     */
    public function getVirtualStockAttribute(): int
    {
        $this->loadMissing('inventory');
        $stock = $this->inventory ? $this->inventory->currentStock : 0;
        
        $parent = $this->parent;
        if ($parent && $this->quantityPerParent > 0) {
            $stock += $parent->virtualStock * $this->quantityPerParent;
        }
        
        return $stock;
    }

    /**
     * Descuenta stock físico de la presentación actual, abriendo cajas/paquetes padres si es necesario.
     */
    public function decreaseStock(int $qtyToDecrease): void
    {
        $inventory = Inventory::firstOrCreate(
            ['presentationId' => $this->presentationId],
            ['currentStock' => 0]
        );

        if ($inventory->currentStock >= $qtyToDecrease) {
            $inventory->currentStock -= $qtyToDecrease;
            $inventory->save();
            return;
        }

        $needed = $qtyToDecrease - $inventory->currentStock;

        // Consumimos todo el stock propio actual
        $inventory->currentStock = 0;
        $inventory->save();

        $parent = $this->parent;
        if ($parent && $this->quantityPerParent > 0) {
            // Cantidad de paquetes padre necesarios a abrir
            $parentPackagesNeeded = (int) ceil($needed / $this->quantityPerParent);

            // Descontar recursivamente del padre
            $parent->decreaseStock($parentPackagesNeeded);

            // Unidades obtenidas tras desempaque
            $unpackedUnits = $parentPackagesNeeded * $this->quantityPerParent;

            // Añadir al stock propio
            $inventory->currentStock += $unpackedUnits;

            // Restar el faltante neto
            $inventory->currentStock -= $needed;
            $inventory->save();
        } else {
            // Si no hay padre configurado, se queda en 0
            $inventory->currentStock = 0;
            $inventory->save();
        }
    }

    /**
     * Calcula en memoria el stock virtual total de cada presentación hoja (unidad mínima).
     *
     * @return array<int, array{presentation: self, productId: int, virtualStock: int}>
     */
    public static function computeAllLeafStocks(): array
    {
        $all = static::with(['inventory', 'product', 'latestPriceHistory'])->get()->keyBy('presentationId');

        if ($all->isEmpty()) {
            return [];
        }

        $parentIdsWithChildren = [];
        foreach ($all as $item) {
            if ($item->parentId !== null) {
                $parentIdsWithChildren[$item->parentId] = true;
            }
        }

        $memo = [];
        $calcVirtual = function (int $id, array $visiting = []) use (&$calcVirtual, &$memo, $all): int {
            if (isset($memo[$id])) {
                return $memo[$id];
            }
            if (isset($visiting[$id])) {
                return 0;
            }
            $node = $all->get($id);
            if (! $node) {
                return 0;
            }
            $visiting[$id] = true;
            $stock = $node->inventory ? (int) $node->inventory->currentStock : 0;

            if ($node->parentId !== null && (int) $node->quantityPerParent > 0) {
                $stock += $calcVirtual((int) $node->parentId, $visiting) * (int) $node->quantityPerParent;
            }

            return $memo[$id] = $stock;
        };

        $leaves = [];
        foreach ($all as $item) {
            if (isset($parentIdsWithChildren[$item->presentationId])) {
                continue;
            }
            $leaves[$item->presentationId] = [
                'presentation' => $item,
                'productId' => (int) $item->productId,
                'virtualStock' => $calcVirtual((int) $item->presentationId),
            ];
        }

        return $leaves;
    }

    /**
     * Calcula el multiplicador hacia la presentación hoja (unidad mínima) para cada presentación.
     *
     * @return array<int, int>
     */
    public static function computeLeafMultipliers(): array
    {
        $all = static::select('presentationId', 'parentId', 'quantityPerParent')->get();

        if ($all->isEmpty()) {
            return [];
        }

        $childrenByParent = [];
        foreach ($all as $item) {
            if ($item->parentId !== null) {
                $childrenByParent[(int) $item->parentId][] = $item;
            }
        }

        $memo = [];
        $calcMultiplier = function (int $id, array $visiting = []) use (&$calcMultiplier, &$memo, $childrenByParent): int {
            if (isset($memo[$id])) {
                return $memo[$id];
            }

            if (isset($visiting[$id]) || empty($childrenByParent[$id])) {
                return $memo[$id] = 1;
            }

            $visiting[$id] = true;
            $child = $childrenByParent[$id][0];
            $qty = max(1, (int) $child->quantityPerParent);

            return $memo[$id] = $qty * $calcMultiplier((int) $child->presentationId, $visiting);
        };

        $multipliers = [];
        foreach ($all as $item) {
            $id = (int) $item->presentationId;
            $multipliers[$id] = $calcMultiplier($id);
        }

        return $multipliers;
    }

    /**
     * Construye una expresión SQL CASE segura para convertir cantidades de una columna presentationId a unidades base.
     */
    public static function buildLeafMultiplierCaseSql(string $column = 'sale_details.presentationId'): string
    {
        $multipliers = array_filter(
            static::computeLeafMultipliers(),
            fn (int $mult): bool => $mult > 1,
        );

        if (empty($multipliers)) {
            return '1';
        }

        $whenClauses = [];
        foreach ($multipliers as $id => $mult) {
            $whenClauses[] = 'WHEN ' . (int) $id . ' THEN ' . (int) $mult;
        }

        return 'CASE ' . $column . ' ' . implode(' ', $whenClauses) . ' ELSE 1 END';
    }
}
