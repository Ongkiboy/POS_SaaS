<?php

namespace App\Modules\Platform\Outlet\Http\Controllers;

use App\Modules\Platform\Outlet\Actions\UpdateOutletSettings;
use App\Modules\Platform\Outlet\Http\Requests\UpdateOutletSettingsRequest;
use App\Modules\Platform\Outlet\Http\Resources\OutletSettingsResource;
use App\Modules\Platform\Outlet\Models\Outlet;
use App\Modules\Platform\Rbac\Services\AccessRules;
use App\Modules\Platform\User\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OutletSettingsController
{
    public function show(Request $request, Outlet $outlet, AccessRules $rules): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        abort_unless($rules->canAssignOutlets($user, [(int) $outlet->getKey()]), 403);

        return ApiResponse::success(
            (new OutletSettingsResource($outlet))->resolve($request),
            'Pengaturan outlet',
        );
    }

    public function update(UpdateOutletSettingsRequest $request, Outlet $outlet, UpdateOutletSettings $action): JsonResponse
    {
        return ApiResponse::success(
            (new OutletSettingsResource($action->handle($outlet, $request->validated())))->resolve($request),
            'Pengaturan outlet diperbarui',
        );
    }
}
