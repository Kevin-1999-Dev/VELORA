<?php

namespace Modules\Catalog\Domain\Entities;

use Modules\Catalog\Domain\ValueObjects\BrandName;
use Modules\Catalog\Domain\ValueObjects\Slug;

final class Brand
{
    public function __construct(
        public readonly ?int $id,
        public readonly BrandName $name,
        public readonly Slug $slug,
        public readonly ?string $description,
        public readonly bool $isActive,
    ) {}

    public static function create(BrandName $name, Slug $slug, ?string $description, bool $isActive): self
    {
        return new self(null, $name, $slug, $description, $isActive);
    }

    public function withId(int $id): self
    {
        return new self($id, $this->name, $this->slug, $this->description, $this->isActive);
    }
}
