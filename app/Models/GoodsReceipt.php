<?php

namespace App\Models;

use App\Enums\StatusBayar;
use App\Enums\StatusPenerimaan;
use Database\Factories\GoodsReceiptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use LogicException;

class GoodsReceipt extends Model
{
    /** @use HasFactory<GoodsReceiptFactory> */
    use HasFactory;

    protected $table = 'goods_receipts';

    protected $primaryKey = 'id_gr';

    protected $fillable = [
        'no_gr', 'id_po', 'id_warehouse', 'id_user', 'tgl_terima',
        'no_faktur_supplier', 'suhu_terima', 'status_bayar',
        'status', 'id_approver', 'tgl_approval', 'alasan_tolak',
        'bukti_path', 'bukti_nama_asli', 'bukti_mime', 'bukti_ukuran',
    ];

    protected function casts(): array
    {
        return [
            'tgl_terima' => 'date:Y-m-d',
            'suhu_terima' => 'decimal:2',
            'status_bayar' => StatusBayar::class,
            'status' => StatusPenerimaan::class,
            'tgl_approval' => 'date:Y-m-d',
            'bukti_ukuran' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Penerimaan barang yang sudah diposting tidak dapat dihapus.'));
    }

    public function po(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'id_po', 'id_po');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'id_warehouse', 'id_warehouse');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_approver', 'id_user');
    }

    public function items(): HasMany
    {
        return $this->hasMany(GrItem::class, 'id_gr', 'id_gr');
    }

    public function batches(): HasManyThrough
    {
        return $this->hasManyThrough(Batch::class, GrItem::class, 'id_gr', 'id_gr_item', 'id_gr', 'id_gr_item');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'id_gr', 'id_gr');
    }
}
