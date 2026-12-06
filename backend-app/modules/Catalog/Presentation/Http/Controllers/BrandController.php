<?php

namespace Modules\Catalog\Presentation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Modules\Catalog\Application\Commands\CreateBrand;
use Modules\Catalog\Application\Commands\CreateBrandCommand;
use Modules\Catalog\Domain\Exceptions\DuplicateBrand;
use Modules\Catalog\Presentation\Http\Requests\StoreBrandRequest;
use Modules\Catalog\Presentation\Http\Resources\BrandResource;

final class BrandController
{
    public function __construct(private readonly CreateBrand $createBrand) {}

    public function store(StoreBrandRequest $request): JsonResponse
    {
        try {
            $brand = $this->createBrand->handle(new CreateBrandCommand(
                name: $request->string('name')->toString(),
                description: $request->input('description'),
                isActive: $request->boolean('is_active', true),
            ));
        } catch (DuplicateBrand) {
            return response()->json([
                'error' => [
                    'code' => 'brand_exists',
                    'message' => 'A brand with this name already exists.',
                ],
            ], 409);
        }

        return response()->json([
            'data' => BrandResource::make($brand)->resolve(),
            'meta' => ['request_id' => (string) Str::uuid()],
        ], 201);
    }
}
