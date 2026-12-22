<?php

namespace App\Models;

use App\Enums\TipeKasBank;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashbankAccount extends Model
{
    protected $table = 'cashbank_accounts';

    protected $primaryKey = 'id_kasbank';

    protected $fillable = ['id_akun', 'nama', 'tipe'];

    protected function casts(): array
    {
        return [
            'tipe' => TipeKasBank::class,
        ];
    }

    public function akun(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'id_akun', 'id_akun');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'id_kasbank', 'id_kasbank');
    }
}
