<?php

namespace Modules\Catalog\Domain\Repositories;

use Modules\Catalog\Domain\Entities\Brand;
use Modules\Catalog\Domain\ValueObjects\Slug;

interface BrandRepository
{
    public function findBySlug(Slug $slug): ?Brand;

    public function save(Brand $brand): Brand;
}
