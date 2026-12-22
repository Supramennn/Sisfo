<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kunci gabungan (id_warehouse, id_batch); perubahan qty dilakukan lewat query builder di service.
 */
class StockBalance extends Model
{
    protected $table = 'stock_balances';

    protected $primaryKey = null;

    public $incrementing = false;

    protected $fillable = ['id_warehouse', 'id_batch', 'qty'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'id_warehouse', 'id_warehouse');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'id_batch', 'id_batch');
    }
}
