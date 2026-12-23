<?php

namespace App\Models;

use App\Enums\StatusPurchaseList;
use Database\Factories\PurchaseListFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class PurchaseList extends Model
{
    /** @use HasFactory<PurchaseListFactory> */
    use HasFactory;

    protected $table = 'purchase_lists';

    protected $primaryKey = 'id_purchase_list';

    protected $fillable = [
        'no_list', 'tgl', 'id_supplier', 'id_user', 'id_po',
        'catatan', 'status', 'total', 'tgl_posting',
    ];

    protected function casts(): array
    {
        return [
            'tgl' => 'date:Y-m-d',
            'tgl_posting' => 'date:Y-m-d',
            'status' => StatusPurchaseList::class,
            'total' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Purchase list tidak dapat dihapus.'));
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'id_supplier', 'id_supplier');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function po(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'id_po', 'id_po');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseListItem::class, 'id_purchase_list', 'id_purchase_list');
    }
}
