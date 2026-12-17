<?php

namespace App\Modules\Platform\Outlet\Http\Controllers;

use App\Modules\Platform\Outlet\Actions\CreateOutlet;
use App\Modules\Platform\Outlet\Actions\ListOutlets;
use App\Modules\Platform\Outlet\Actions\UpdateOutlet;
use App\Modules\Platform\Outlet\Http\Requests\StoreOutletRequest;
use App\Modules\Platform\Outlet\Http\Requests\UpdateOutletRequest;
use App\Modules\Platform\Outlet\Http\Resources\OutletResource;
use App\Modules\Platform\Outlet\Models\Outlet;
use App\Modules\Platform\User\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OutletController
{
    public function index(Request $request, ListOutlets $action): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $status = $request->query('status');

        return ApiResponse::success(
            OutletResource::collection($action->handle($user, is_string($status) ? $status : null))->resolve($request),
            'Daftar outlet',
        );
    }

    public function store(StoreOutletRequest $request, CreateOutlet $action): JsonResponse
    {
        $outlet = $action->handle($request->validated());

        return ApiResponse::success(
            (new OutletResource($outlet))->resolve($request),
            'Outlet dibuat',
            status: 201,
        );
    }

    public function update(UpdateOutletRequest $request, Outlet $outlet, UpdateOutlet $action): JsonResponse
    {
        return ApiResponse::success(
            (new OutletResource($action->handle($outlet, $request->validated())))->resolve($request),
            'Outlet diperbarui',
        );
    }
}
