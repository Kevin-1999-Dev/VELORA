<?php

namespace Modules\Identity\Domain\Repositories;

use Modules\Identity\Domain\Entities\User;
use Modules\Identity\Domain\ValueObjects\Email;

interface UserRepository
{
    public function findByEmail(Email $email): ?User;

    public function save(User $user): User;
}
