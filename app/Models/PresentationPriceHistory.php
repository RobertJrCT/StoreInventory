<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PresentationPriceHistory extends Model
{
    use HasFactory;

    protected $table = 'presentation_price_histories';

    protected $primaryKey = 'priceHistoryId';

    protected $fillable = [
        'presentationId',
        'price',
        'source',
        'idPDetail',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function presentation()
    {
        return $this->belongsTo(ProductPresentation::class, 'presentationId', 'presentationId');
    }

    public function purchaseDetail()
    {
        return $this->belongsTo(PurchaseDetails::class, 'idPDetail', 'idPDetail');
    }
}
