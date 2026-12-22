<?php

namespace App\Models;

use App\Enums\AkunTipe;
use App\Enums\SaldoNormal;
use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'accounts';

    protected $primaryKey = 'id_akun';

    protected $fillable = ['kode', 'nama', 'tipe', 'saldo_normal'];

    protected function casts(): array
    {
        return [
            'tipe' => AkunTipe::class,
            'saldo_normal' => SaldoNormal::class,
        ];
    }
}
