<?php

namespace Modules\Catalog\Infrastructure\Repositories;

use Modules\Catalog\Domain\Entities\Brand;
use Modules\Catalog\Domain\Repositories\BrandRepository;
use Modules\Catalog\Domain\ValueObjects\BrandName;
use Modules\Catalog\Domain\ValueObjects\Slug;
use Modules\Catalog\Infrastructure\Eloquent\BrandModel;

final class EloquentBrandRepository implements BrandRepository
{
    public function findBySlug(Slug $slug): ?Brand
    {
        $model = BrandModel::query()->where('slug', $slug->value)->first();

        return $model === null ? null : $this->toDomain($model);
    }

    public function save(Brand $brand): Brand
    {
        $model = $brand->id === null ? new BrandModel : BrandModel::query()->findOrFail($brand->id);
        $model->name = $brand->name->value;
        $model->slug = $brand->slug->value;
        $model->description = $brand->description;
        $model->is_active = $brand->isActive;
        $model->save();

        return $this->toDomain($model);
    }

    private function toDomain(BrandModel $model): Brand
    {
        return new Brand(
            id: $model->id,
            name: BrandName::fromString($model->name),
            slug: Slug::fromString($model->slug),
            description: $model->description,
            isActive: (bool) $model->is_active,
        );
    }
}
