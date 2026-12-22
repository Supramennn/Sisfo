<?php

namespace App\Models;

use App\Enums\WarehouseTipe;
use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'warehouses';

    protected $primaryKey = 'id_warehouse';

    protected $fillable = ['nama', 'tipe'];

    protected function casts(): array
    {
        return ['tipe' => WarehouseTipe::class];
    }
}
