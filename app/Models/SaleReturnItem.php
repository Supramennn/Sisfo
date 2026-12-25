<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SaleReturnItem extends Model
{
    protected $table = 'sale_return_items';

    protected $primaryKey = 'id_sale_return_item';

    protected $fillable = ['id_sale_return', 'id_sale_item', 'qty', 'harga', 'hpp'];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'harga' => 'decimal:2',
            'hpp' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Item koreksi penjualan tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Item koreksi penjualan tidak dapat dihapus.'));
    }

    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class, 'id_sale_return', 'id_sale_return');
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class, 'id_sale_item', 'id_sale_item');
    }
}
