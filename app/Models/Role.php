<?php

namespace App\Models;

use Spatie\Permission\Contracts\Role as RoleContract;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    protected $table = 'roles';

    protected $primaryKey = 'id_role';

    public $incrementing = true;

    protected $keyType = 'int';

    /**
     * Spatie membaca atribut 'name'; kolom skema tetap nama_role.
     */
    public function getNameAttribute(): ?string
    {
        return $this->attributes['nama_role'] ?? null;
    }

    public function setNameAttribute(?string $value): void
    {
        $this->attributes['nama_role'] = $value;
    }

    protected static function findByParam(array $params = []): ?RoleContract
    {
        if (array_key_exists('name', $params)) {
            $params['nama_role'] = $params['name'];
            unset($params['name']);
        }

        return parent::findByParam($params);
    }
}
