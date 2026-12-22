<?php

namespace App\Models;

use App\Enums\AksiAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AuditLog extends Model
{
    protected $table = 'audit_logs';

    protected $primaryKey = 'id_log';

    protected $fillable = [
        'id_user', 'tabel', 'id_record', 'aksi', 'nilai_lama', 'nilai_baru', 'waktu',
    ];

    protected function casts(): array
    {
        return [
            'aksi' => AksiAudit::class,
            'nilai_lama' => 'array',
            'nilai_baru' => 'array',
            'waktu' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Audit log tidak dapat dihapus.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }
}
