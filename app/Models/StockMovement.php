<?php

namespace App\Models;

use App\Enums\TipeMutasi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockMovement extends Model
{
    protected $table = 'stock_movements';

    protected $primaryKey = 'id_mutasi';

    protected $fillable = [
        'tgl', 'id_item', 'id_batch', 'id_warehouse', 'tipe_mutasi',
        'qty', 'nilai', 'ref_tipe', 'ref_id',
    ];

    protected function casts(): array
    {
        return [
            'tgl' => 'date:Y-m-d',
            'tipe_mutasi' => TipeMutasi::class,
            'qty' => 'decimal:3',
            'nilai' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Kartu stok tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Kartu stok tidak dapat dihapus.'));
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'id_item', 'id_item');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'id_batch', 'id_batch');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'id_warehouse', 'id_warehouse');
    }
}
