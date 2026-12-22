<?php

namespace App\Models;

use App\Enums\StatusOpname;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class OpnameItem extends Model
{
    protected $table = 'opname_items';

    protected $primaryKey = 'id_opname_item';

    protected $fillable = ['id_opname', 'id_item', 'qty_sistem', 'qty_fisik', 'selisih', 'nilai_selisih'];

    protected function casts(): array
    {
        return [
            'qty_sistem' => 'decimal:3',
            'qty_fisik' => 'decimal:3',
            'selisih' => 'decimal:3',
            'nilai_selisih' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (OpnameItem $item) {
            $opname = $item->opname()->first();

            if (! $opname || $opname->status !== StatusOpname::DRAFT) {
                throw new LogicException('Item opname yang sudah diajukan atau diposting tidak dapat dihapus.');
            }
        });
    }

    public function opname(): BelongsTo
    {
        return $this->belongsTo(Opname::class, 'id_opname', 'id_opname');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'id_item', 'id_item');
    }
}
