<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class Payment extends Model
{
    protected $table = 'payments';

    protected $primaryKey = 'id_bayar';

    protected $fillable = ['id_gr', 'id_kasbank', 'id_user', 'tgl', 'jumlah'];

    protected function casts(): array
    {
        return [
            'tgl' => 'date:Y-m-d',
            'jumlah' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Pembayaran yang sudah diposting tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Pembayaran yang sudah diposting tidak dapat dihapus.'));
    }

    public function gr(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'id_gr', 'id_gr');
    }

    public function kasbank(): BelongsTo
    {
        return $this->belongsTo(CashbankAccount::class, 'id_kasbank', 'id_kasbank');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }
}
