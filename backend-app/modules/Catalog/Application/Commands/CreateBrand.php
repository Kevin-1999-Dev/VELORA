<?php

namespace Modules\Catalog\Application\Commands;

use Modules\Catalog\Domain\Entities\Brand;
use Modules\Catalog\Domain\Exceptions\DuplicateBrand;
use Modules\Catalog\Domain\Repositories\BrandRepository;
use Modules\Catalog\Domain\ValueObjects\BrandName;
use Modules\Catalog\Domain\ValueObjects\Slug;

final class CreateBrand
{
    public function __construct(private readonly BrandRepository $brands) {}

    public function handle(CreateBrandCommand $command): Brand
    {
        $name = BrandName::fromString($command->name);
        $slug = Slug::fromName($name);

        if ($this->brands->findBySlug($slug) !== null) {
            throw DuplicateBrand::forSlug($slug->value);
        }

        return $this->brands->save(Brand::create(
            name: $name,
            slug: $slug,
            description: $command->description,
            isActive: $command->isActive,
        ));
    }
}
