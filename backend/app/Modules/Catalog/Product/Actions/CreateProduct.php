<?php

namespace App\Modules\Catalog\Product\Actions;

use App\Modules\Catalog\Product\Models\Product;
use App\Modules\Catalog\Product\Services\ProductImageStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class CreateProduct
{
    public function __construct(private readonly ProductImageStorage $images) {}

    /** @param  array<string, mixed>  $data */
    public function handle(array $data, ?UploadedFile $image): Product
    {
        $path = $image !== null ? $this->images->store($image) : null;

        try {
            return DB::transaction(fn (): Product => Product::create($data + [
                'status' => 'ACTIVE',
                'image_path' => $path,
            ]));
        } catch (Throwable $e) {
            $this->images->delete($path);

            throw $e;
        }
    }
}
