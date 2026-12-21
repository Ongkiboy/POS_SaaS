<?php

namespace App\Modules\Platform\Outlet\Actions;

use App\Modules\Platform\Outlet\Models\Outlet;
use Illuminate\Support\Facades\DB;

class CreateOutlet
{
    /** @param  array<string, mixed>  $data */
    public function handle(array $data): Outlet
    {
        return DB::transaction(fn (): Outlet => Outlet::create($data + ['status' => 'ACTIVE'])->refresh());
    }
}
