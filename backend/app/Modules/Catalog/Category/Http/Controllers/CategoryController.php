<?php

namespace App\Modules\Catalog\Category\Http\Controllers;

use App\Modules\Catalog\Category\Actions\CreateCategory;
use App\Modules\Catalog\Category\Actions\DeleteCategory;
use App\Modules\Catalog\Category\Actions\ListCategories;
use App\Modules\Catalog\Category\Actions\UpdateCategory;
use App\Modules\Catalog\Category\Http\Requests\StoreCategoryRequest;
use App\Modules\Catalog\Category\Http\Requests\UpdateCategoryRequest;
use App\Modules\Catalog\Category\Http\Resources\CategoryResource;
use App\Modules\Catalog\Category\Models\Category;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CategoryController
{
    public function index(Request $request, ListCategories $action): JsonResponse
    {
        $status = $request->query('status');

        return ApiResponse::success(
            CategoryResource::collection($action->handle(is_string($status) ? $status : null))->resolve($request),
            'Daftar kategori',
        );
    }

    public function store(StoreCategoryRequest $request, CreateCategory $action): JsonResponse
    {
        $category = $action->handle($request->validated());

        return ApiResponse::success(
            (new CategoryResource($category))->resolve($request),
            'Kategori dibuat',
            status: 201,
        );
    }

    public function update(UpdateCategoryRequest $request, Category $category, UpdateCategory $action): JsonResponse
    {
        return ApiResponse::success(
            (new CategoryResource($action->handle($category, $request->validated())))->resolve($request),
            'Kategori diperbarui',
        );
    }

    public function destroy(Category $category, DeleteCategory $action): JsonResponse
    {
        $action->handle($category);

        return ApiResponse::success(null, 'Kategori dihapus');
    }
}
