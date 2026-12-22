<?php

namespace App\Models;

use App\Enums\SumberJurnal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Journal extends Model
{
    protected $table = 'journals';

    protected $primaryKey = 'id_jurnal';

    protected $fillable = [
        'no_jurnal', 'tgl', 'id_periode', 'ref_tipe', 'ref_id',
        'keterangan', 'sumber', 'id_user',
    ];

    protected function casts(): array
    {
        return [
            'tgl' => 'date:Y-m-d',
            'ref_id' => 'integer',
            'sumber' => SumberJurnal::class,
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Jurnal terposting tidak dapat diubah. Gunakan jurnal balik.'));
        static::deleting(fn () => throw new LogicException('Jurnal terposting tidak dapat dihapus. Gunakan jurnal balik.'));
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class, 'id_periode', 'id_periode');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'id_jurnal', 'id_jurnal');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function totalDebit(): string
    {
        $total = '0.00';

        foreach ($this->lines as $line) {
            $total = bcadd($total, (string) $line->debit, 2);
        }

        return $total;
    }

    public function totalKredit(): string
    {
        $total = '0.00';

        foreach ($this->lines as $line) {
            $total = bcadd($total, (string) $line->kredit, 2);
        }

        return $total;
    }
}
