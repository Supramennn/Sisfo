<?php

namespace App\Models;

use App\Enums\StatusTransfer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class TransferItem extends Model
{
    protected $table = 'transfer_items';

    protected $primaryKey = 'id_trf_item';

    protected $fillable = ['id_transfer', 'id_batch', 'qty_kirim', 'qty_terima', 'alasan_selisih'];

    protected function casts(): array
    {
        return [
            'qty_kirim' => 'decimal:3',
            'qty_terima' => 'decimal:3',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (TransferItem $item) {
            $transfer = $item->transfer()->first();

            if (! $transfer || $transfer->status !== StatusTransfer::DRAFT) {
                throw new LogicException('Item transfer terposting tidak dapat dihapus.');
            }
        });
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class, 'id_transfer', 'id_transfer');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'id_batch', 'id_batch');
    }
}
