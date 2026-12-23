<?php

namespace App\Models;

use App\Enums\StatusPo;
use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use HasFactory;

    protected $table = 'purchase_orders';

    protected $primaryKey = 'id_po';

    protected $fillable = ['no_po', 'id_supplier', 'id_user', 'tgl_po', 'tgl_dibutuhkan', 'status', 'total'];

    protected function casts(): array
    {
        return [
            'tgl_po' => 'date:Y-m-d',
            'tgl_dibutuhkan' => 'date:Y-m-d',
            'status' => StatusPo::class,
            'total' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Purchase order tidak dapat dihapus. Batalkan dokumen bila perlu.'));
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'id_supplier', 'id_supplier');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PoItem::class, 'id_po', 'id_po');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class, 'id_po', 'id_po');
    }

    public function purchaseList(): HasOne
    {
        return $this->hasOne(PurchaseList::class, 'id_po', 'id_po');
    }
}
