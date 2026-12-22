<?php

namespace App\Models;

use App\Enums\JenisWaste;
use Database\Factories\WasteItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class WasteItem extends Model
{
    /** @use HasFactory<WasteItemFactory> */
    use HasFactory;

    protected $table = 'waste_items';

    protected $primaryKey = 'id_waste_item';

    protected $fillable = ['id_waste', 'id_batch', 'jenis', 'qty', 'nilai'];

    protected function casts(): array
    {
        return [
            'jenis' => JenisWaste::class,
            'qty' => 'decimal:3',
            'nilai' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Waste yang sudah tercatat tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Waste yang sudah tercatat tidak dapat dihapus.'));
    }

    public function waste(): BelongsTo
    {
        return $this->belongsTo(Waste::class, 'id_waste', 'id_waste');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'id_batch', 'id_batch');
    }
}
