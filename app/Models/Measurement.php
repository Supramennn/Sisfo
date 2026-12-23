<?php

namespace App\Models;

use Database\Factories\MeasurementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Measurement extends Model
{
    /** @use HasFactory<MeasurementFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'measurements';

    protected $primaryKey = 'id_measurement';

    protected $fillable = ['kode', 'nama', 'simbol', 'deskripsi', 'aktif'];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    public function itemsBeli(): HasMany
    {
        return $this->hasMany(Item::class, 'id_satuan_beli', 'id_measurement');
    }

    public function itemsPakai(): HasMany
    {
        return $this->hasMany(Item::class, 'id_satuan_pakai', 'id_measurement');
    }
}
