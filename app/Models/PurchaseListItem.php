<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseListItem extends Model
{
    protected $table = 'purchase_list_items';

    protected $primaryKey = 'id_purchase_list_item';

    protected $fillable = ['id_purchase_list', 'id_item', 'qty', 'harga', 'subtotal', 'catatan'];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'harga' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    public function purchaseList(): BelongsTo
    {
        return $this->belongsTo(PurchaseList::class, 'id_purchase_list', 'id_purchase_list');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'id_item', 'id_item');
    }
}
