<?php

namespace App\Models;

use App\Enums\JenisKoreksiSale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class SaleReturn extends Model
{
    protected $table = 'sale_returns';

    protected $primaryKey = 'id_sale_return';

    protected $fillable = [
        'no_retur', 'tgl', 'id_sale', 'id_user', 'jenis', 'alasan',
        'subtotal', 'pb1', 'total', 'hpp',
    ];

    protected function casts(): array
    {
        return [
            'tgl' => 'date:Y-m-d',
            'jenis' => JenisKoreksiSale::class,
            'subtotal' => 'decimal:2',
            'pb1' => 'decimal:2',
            'total' => 'decimal:2',
            'hpp' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Dokumen koreksi penjualan tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Dokumen koreksi penjualan tidak dapat dihapus.'));
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'id_sale', 'id_sale');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class, 'id_sale_return', 'id_sale_return');
    }
}
