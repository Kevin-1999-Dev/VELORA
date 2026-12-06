<?php

namespace Modules\Catalog\Application\Commands;

final class CreateBrandCommand
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $description,
        public readonly bool $isActive,
    ) {}
}
