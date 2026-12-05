<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Modules\Identity\Infrastructure\Eloquent\UserModel;

/**
 * @deprecated Use Modules\Identity\Infrastructure\Eloquent\UserModel directly.
 * Kept as a thin alias so existing Laravel configuration and tooling keep working.
 */
#[Fillable(['name', 'email', 'password', 'role_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends UserModel {}
