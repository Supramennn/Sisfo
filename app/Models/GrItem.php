<?php

namespace App\Models;

use Database\Factories\GrItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrItem extends Model
{
    /** @use HasFactory<GrItemFactory> */
    use HasFactory;

    protected $table = 'gr_items';

    protected $primaryKey = 'id_gr_item';

    protected $fillable = ['id_gr', 'id_item', 'qty_diterima', 'qty_ditolak', 'harga_satuan', 'alasan_tolak', 'no_batch', 'tgl_kedaluwarsa'];

    protected function casts(): array
    {
        return [
            'qty_diterima' => 'decimal:3',
            'qty_ditolak' => 'decimal:3',
            'harga_satuan' => 'decimal:2',
            'tgl_kedaluwarsa' => 'date:Y-m-d',
        ];
    }

    public function gr(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'id_gr', 'id_gr');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'id_item', 'id_item');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class, 'id_gr_item', 'id_gr_item');
    }
}
