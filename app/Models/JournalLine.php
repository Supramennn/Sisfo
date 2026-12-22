<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class JournalLine extends Model
{
    protected $table = 'journal_lines';

    protected $primaryKey = 'id_line';

    protected $fillable = ['id_jurnal', 'id_akun', 'debit', 'kredit'];

    protected function casts(): array
    {
        return [
            'debit' => 'decimal:2',
            'kredit' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Baris jurnal tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Baris jurnal tidak dapat dihapus.'));
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'id_jurnal', 'id_jurnal');
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'id_akun', 'id_akun');
    }
}
