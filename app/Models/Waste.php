<?php

namespace App\Models;

use Database\Factories\WasteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Waste extends Model
{
    /** @use HasFactory<WasteFactory> */
    use HasFactory;

    protected $table = 'wastes';

    protected $primaryKey = 'id_waste';

    protected $fillable = ['tgl', 'id_warehouse', 'id_user', 'catatan'];

    protected function casts(): array
    {
        return ['tgl' => 'date:Y-m-d'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Waste yang sudah tercatat tidak dapat dihapus.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'id_warehouse', 'id_warehouse');
    }

    public function items(): HasMany
    {
        return $this->hasMany(WasteItem::class, 'id_waste', 'id_waste');
    }

    public function totalNilai(): string
    {
        $total = '0.00';

        foreach ($this->items as $item) {
            $total = bcadd($total, (string) $item->nilai, 2);
        }

        return $total;
    }
}
