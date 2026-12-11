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
        'presentationPrice',
        'quantityPerParent',
    ];

    protected function casts(): array
    {
        return [
            'presentationPrice' => 'decimal:2',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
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
        $all = static::with(['inventory', 'product'])->get()->keyBy('presentationId');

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
}
