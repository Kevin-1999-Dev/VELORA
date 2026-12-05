<?php

namespace Modules\Identity\Application\Commands;

final class CreateRoleCommand
{
    public function __construct(
        public readonly string $name,
        public readonly string $displayName,
    ) {}
}
