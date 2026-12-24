<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LegacyIdMap extends Model
{
    protected $table = 'legacy_id_maps';

    protected $primaryKey = 'id_map';

    protected $fillable = ['legacy_table', 'legacy_key', 'new_table', 'new_id'];
}
