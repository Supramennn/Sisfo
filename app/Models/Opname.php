<?php

namespace App\Models;

use App\Enums\StatusOpname;
use Database\Factories\OpnameFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Opname extends Model
{
    /** @use HasFactory<OpnameFactory> */
    use HasFactory;

    protected $table = 'opnames';

    protected $primaryKey = 'id_opname';

    protected $fillable = ['no_opname', 'tgl', 'id_warehouse', 'status', 'id_user', 'id_approver', 'tgl_posting'];

    protected function casts(): array
    {
        return [
            'tgl' => 'date:Y-m-d',
            'tgl_posting' => 'date:Y-m-d',
            'status' => StatusOpname::class,
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Dokumen opname tidak dapat dihapus.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_approver', 'id_user');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'id_warehouse', 'id_warehouse');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OpnameItem::class, 'id_opname', 'id_opname');
    }
}
