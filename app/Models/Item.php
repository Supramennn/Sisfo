<?php

namespace App\Models;

use App\Enums\ItemKategori;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'items';

    protected $primaryKey = 'id_item';

    protected $fillable = [
        'kode', 'nama', 'kategori', 'id_satuan_beli', 'id_satuan_pakai',
        'satuan_beli', 'satuan_pakai',
        'konversi', 'shelf_life_hari', 'stok_min', 'harga_beli_terakhir', 'aktif',
    ];

    protected function casts(): array
    {
        return [
            'kategori' => ItemKategori::class,
            'shelf_life_hari' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function opnameItems(): HasMany
    {
        return $this->hasMany(OpnameItem::class, 'id_item', 'id_item');
    }

    public function satuanBeli(): BelongsTo
    {
        return $this->belongsTo(Measurement::class, 'id_satuan_beli', 'id_measurement');
    }

    public function satuanPakai(): BelongsTo
    {
        return $this->belongsTo(Measurement::class, 'id_satuan_pakai', 'id_measurement');
    }
}
