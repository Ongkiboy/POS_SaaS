<?php

namespace App\Modules\Platform\Outlet\Actions;

use App\Modules\Platform\Outlet\Models\Outlet;
use Illuminate\Support\Facades\DB;

class UpdateOutlet
{
    /** @param  array<string, mixed>  $data */
    public function handle(Outlet $outlet, array $data): Outlet
    {
        return DB::transaction(function () use ($outlet, $data): Outlet {
            $outlet->update($data);

            return $outlet->refresh();
        });
    }
}
