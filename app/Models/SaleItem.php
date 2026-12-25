<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class SaleItem extends Model
{
    protected $table = 'sale_items';

    protected $primaryKey = 'id_sale_item';

    protected $fillable = ['id_sale', 'id_menu', 'qty', 'harga', 'hpp'];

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
        static::deleting(fn () => throw new LogicException('Item penjualan tidak dapat dihapus.'));
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'id_sale', 'id_sale');
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class, 'id_menu', 'id_menu');
    }

    public function returnItems(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class, 'id_sale_item', 'id_sale_item');
    }
}
