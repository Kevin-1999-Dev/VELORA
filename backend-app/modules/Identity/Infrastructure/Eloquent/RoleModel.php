<?php

namespace Modules\Identity\Infrastructure\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'display_name'])]
class RoleModel extends Model
{
    protected $table = 'roles';

    public function users(): HasMany
    {
        return $this->hasMany(UserModel::class, 'role_id');
    }
}
