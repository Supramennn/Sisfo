<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalMapping extends Model
{
    protected $table = 'journal_mappings';

    protected $primaryKey = 'id_map';

    protected $fillable = ['event', 'id_akun_debit', 'id_akun_kredit'];

    public function akunDebit(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'id_akun_debit', 'id_akun');
    }

    public function akunKredit(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'id_akun_kredit', 'id_akun');
    }
}
