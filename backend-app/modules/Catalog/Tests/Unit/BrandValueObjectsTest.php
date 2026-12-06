<?php

use Modules\Catalog\Domain\ValueObjects\BrandName;
use Modules\Catalog\Domain\ValueObjects\Slug;

test('brand names are trimmed and bounded', function () {
    expect(BrandName::fromString('  Nike  ')->value)->toBe('Nike');
});

test('empty brand names are rejected', function () {
    BrandName::fromString('   ');
})->throws(InvalidArgumentException::class);

test('slugs are generated from brand names', function () {
    expect(Slug::fromName(BrandName::fromString('Louis Vuitton'))->value)->toBe('louis-vuitton')
        ->and(Slug::fromName(BrandName::fromString('Adidas'))->value)->toBe('adidas');
});
