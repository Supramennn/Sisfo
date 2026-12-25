<?php

namespace App\Models;

use App\Enums\MetodeBayar;
use App\Enums\StatusSale;
use Database\Factories\SaleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Sale extends Model
{
    /** @use HasFactory<SaleFactory> */
    use HasFactory;

    protected $table = 'sales';

    protected $primaryKey = 'id_sale';

    protected $fillable = [
        'no_sale', 'tgl', 'id_user', 'subtotal', 'pb1', 'total',
        'metode_bayar', 'status',
    ];

    protected function casts(): array
    {
        return [
            'tgl' => 'date:Y-m-d',
            'subtotal' => 'decimal:2',
            'pb1' => 'decimal:2',
            'total' => 'decimal:2',
            'metode_bayar' => MetodeBayar::class,
            'status' => StatusSale::class,
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Penjualan tidak dapat dihapus.'));
        static::updating(function (Sale $sale) {
            if ($sale->getRawOriginal('status') !== StatusSale::MENUNGGU_STOK->value) {
                throw new LogicException('Penjualan yang sudah diposting tidak dapat diubah.');
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class, 'id_sale', 'id_sale');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class, 'id_sale', 'id_sale');
    }

    public function totalHpp(): string
    {
        $total = '0.00';

        foreach ($this->items as $item) {
            $total = bcadd($total, (string) $item->hpp, 2);
        }

        return $total;
    }
}
