<?php

namespace App\Modules\Catalog\Product\Http\Controllers;

use App\Modules\Catalog\Product\Actions\CreateProduct;
use App\Modules\Catalog\Product\Actions\DeleteProduct;
use App\Modules\Catalog\Product\Actions\ListProducts;
use App\Modules\Catalog\Product\Actions\UpdateProduct;
use App\Modules\Catalog\Product\Http\Requests\StoreProductRequest;
use App\Modules\Catalog\Product\Http\Requests\UpdateProductRequest;
use App\Modules\Catalog\Product\Http\Resources\ProductResource;
use App\Modules\Catalog\Product\Models\Product;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ProductController
{
    public function index(Request $request, ListProducts $action): JsonResponse
    {
        $status = $request->query('status');
        $categoryId = $request->filled('category_id') ? $request->integer('category_id') : null;

        return ApiResponse::success(
            ProductResource::collection($action->handle($categoryId, is_string($status) ? $status : null))->resolve($request),
            'Daftar produk',
        );
    }

    public function store(StoreProductRequest $request, CreateProduct $action): JsonResponse
    {
        $product = $action->handle($request->payload(), $request->uploadedImage());

        return ApiResponse::success(
            (new ProductResource($product))->resolve($request),
            'Produk dibuat',
            status: 201,
        );
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        return ApiResponse::success((new ProductResource($product))->resolve($request), 'Detail produk');
    }

    public function update(UpdateProductRequest $request, Product $product, UpdateProduct $action): JsonResponse
    {
        $updated = $action->handle($product, $request->payload(), $request->uploadedImage());

        return ApiResponse::success((new ProductResource($updated))->resolve($request), 'Produk diperbarui');
    }

    public function destroy(Product $product, DeleteProduct $action): JsonResponse
    {
        $action->handle($product);

        return ApiResponse::success(null, 'Produk dihapus');
    }
}
