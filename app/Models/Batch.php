<?php

namespace App\Models;

use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Batch extends Model
{
    /** @use HasFactory<BatchFactory> */
    use HasFactory;

    protected $table = 'batches';

    protected $primaryKey = 'id_batch';

    protected $fillable = [
        'id_item', 'id_gr_item', 'no_batch', 'tgl_terima',
        'tgl_kedaluwarsa', 'qty_awal', 'harga_satuan',
    ];

    protected function casts(): array
    {
        return [
            'tgl_terima' => 'date:Y-m-d',
            'tgl_kedaluwarsa' => 'date:Y-m-d',
            'qty_awal' => 'decimal:3',
            'harga_satuan' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Batch tidak dapat dihapus.'));
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'id_item', 'id_item');
    }

    public function grItem(): BelongsTo
    {
        return $this->belongsTo(GrItem::class, 'id_gr_item', 'id_gr_item');
    }

    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class, 'id_batch', 'id_batch');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'id_batch', 'id_batch');
    }

    public function transferItems(): HasMany
    {
        return $this->hasMany(TransferItem::class, 'id_batch', 'id_batch');
    }

    public function wasteItems(): HasMany
    {
        return $this->hasMany(WasteItem::class, 'id_batch', 'id_batch');
    }
}
