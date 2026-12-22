<?php

namespace App\Models;

use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'suppliers';

    protected $primaryKey = 'id_supplier';

    protected $fillable = ['nama', 'kontak', 'alamat', 'termin_hari'];

    protected function casts(): array
    {
        return ['termin_hari' => 'integer'];
    }
}
