<?php

namespace App\Models;

use App\Enums\JenisMenu;
use Database\Factories\MenuFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Menu extends Model
{
    /** @use HasFactory<MenuFactory> */
    use HasFactory;

    protected $table = 'menus';

    protected $primaryKey = 'id_menu';

    protected $fillable = ['nama', 'jenis', 'harga_jual', 'aktif'];

    protected function casts(): array
    {
        return [
            'jenis' => JenisMenu::class,
            'harga_jual' => 'decimal:2',
            'aktif' => 'boolean',
        ];
    }

    public function recipes(): HasMany
    {
        return $this->hasMany(Recipe::class, 'id_menu', 'id_menu');
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class, 'id_menu', 'id_menu');
    }
}
