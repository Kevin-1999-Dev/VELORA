<?php

use Modules\Catalog\Application\Commands\CreateBrand;
use Modules\Catalog\Application\Commands\CreateBrandCommand;
use Modules\Catalog\Domain\Entities\Brand;
use Modules\Catalog\Domain\Exceptions\DuplicateBrand;
use Modules\Catalog\Domain\Repositories\BrandRepository;
use Modules\Catalog\Domain\ValueObjects\Slug;

final class InMemoryBrandRepository implements BrandRepository
{
    /** @var array<string, Brand> */
    private array $brands = [];

    public function findBySlug(Slug $slug): ?Brand
    {
        return $this->brands[$slug->value] ?? null;
    }

    public function save(Brand $brand): Brand
    {
        $saved = $brand->withId(count($this->brands) + 1);
        $this->brands[$saved->slug->value] = $saved;

        return $saved;
    }
}

test('creates a brand with a generated slug', function () {
    $brand = (new CreateBrand($repo = new InMemoryBrandRepository))->handle(
        new CreateBrandCommand('Adidas', 'Sportswear', true),
    );

    expect($brand->id)->toBe(1)
        ->and($brand->slug->value)->toBe('adidas')
        ->and($brand->description)->toBe('Sportswear')
        ->and($repo->findBySlug(Slug::fromString('adidas')))->not->toBeNull();
});

test('rejects a duplicate brand slug', function () {
    $useCase = new CreateBrand(new InMemoryBrandRepository);

    $useCase->handle(new CreateBrandCommand('Adidas', null, true));
    $useCase->handle(new CreateBrandCommand('Adidas', null, true));
})->throws(DuplicateBrand::class);
