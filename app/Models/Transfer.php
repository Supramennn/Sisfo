<?php

namespace App\Models;

use App\Enums\StatusTransfer;
use Database\Factories\TransferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Transfer extends Model
{
    /** @use HasFactory<TransferFactory> */
    use HasFactory;

    protected $table = 'transfers';

    protected $primaryKey = 'id_transfer';

    protected $fillable = ['no_transfer', 'wh_asal', 'wh_tujuan', 'id_user', 'tgl', 'status'];

    protected function casts(): array
    {
        return [
            'tgl' => 'date:Y-m-d',
            'status' => StatusTransfer::class,
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Transfer tidak dapat dihapus. Batalkan dokumen bila masih draf.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function warehouseAsal(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'wh_asal', 'id_warehouse');
    }

    public function warehouseTujuan(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'wh_tujuan', 'id_warehouse');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransferItem::class, 'id_transfer', 'id_transfer');
    }
}
