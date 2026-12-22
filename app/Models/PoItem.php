<?php

namespace App\Models;

use Database\Factories\PoItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PoItem extends Model
{
    /** @use HasFactory<PoItemFactory> */
    use HasFactory;

    protected $table = 'po_items';

    protected $primaryKey = 'id_po_item';

    protected $fillable = ['id_po', 'id_item', 'qty', 'harga', 'subtotal'];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'harga' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    public function po(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'id_po', 'id_po');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'id_item', 'id_item');
    }
}
