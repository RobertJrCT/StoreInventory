<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use HasFactory;

    protected $table = 'suppliers';

    protected $primaryKey = 'supplierId';

    protected $fillable = [
        'supplierName',
        'supplierPhone',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function products()
    {
        return $this->belongsToMany(Products::class, 'product_supplier', 'supplierId', 'productId')
            ->withTimestamps();
    }

    public function purchaseDetails()
    {
        return $this->hasMany(PurchaseDetails::class, 'supplierId', 'supplierId');
    }
}
