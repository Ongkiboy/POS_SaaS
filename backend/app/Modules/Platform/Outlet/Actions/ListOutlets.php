<?php

namespace App\Modules\Platform\Outlet\Actions;

use App\Modules\Platform\Outlet\Models\Outlet;
use App\Modules\Platform\User\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ListOutlets
{
    /** @return Collection<int, Outlet> */
    public function handle(User $user, ?string $status = null): Collection
    {
        return Outlet::query()
            ->when(! $user->hasRole('OWNER'), fn ($q) => $q->whereIn('id', $user->outlets()->pluck('outlets.id')))
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }
}
