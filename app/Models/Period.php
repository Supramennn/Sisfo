<?php

namespace App\Models;

use App\Enums\PeriodeStatus;
use Database\Factories\PeriodFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Period extends Model
{
    /** @use HasFactory<PeriodFactory> */
    use HasFactory;

    protected $table = 'periods';

    protected $primaryKey = 'id_periode';

    protected $fillable = ['bulan', 'tahun', 'status'];

    protected function casts(): array
    {
        return [
            'bulan' => 'integer',
            'tahun' => 'integer',
            'status' => PeriodeStatus::class,
        ];
    }

    public function journals(): HasMany
    {
        return $this->hasMany(Journal::class, 'id_periode', 'id_periode');
    }
}
