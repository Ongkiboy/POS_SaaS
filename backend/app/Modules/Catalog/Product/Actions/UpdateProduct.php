<?php

namespace App\Modules\Catalog\Product\Actions;

use App\Modules\Catalog\Product\Models\Product;
use App\Modules\Catalog\Product\Services\ProductImageStorage;
use App\Modules\Platform\Audit\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class UpdateProduct
{
    public function __construct(private readonly ProductImageStorage $images) {}

    /** @param  array<string, mixed>  $data */
    public function handle(Product $product, array $data, ?UploadedFile $image): Product
    {
        $newPath = $image !== null ? $this->images->store($image) : null;
        $oldPath = $product->image_path;
        $oldPrice = $product->selling_price;

        try {
            return DB::transaction(function () use ($product, $data, $newPath, $oldPath, $oldPrice): Product {
                if ($newPath !== null) {
                    $data['image_path'] = $newPath;
                }

                $product->update($data);

                if ($product->wasChanged('selling_price')) {
                    AuditLogger::log(
                        'PRODUCT_PRICE_CHANGED',
                        $product,
                        ['selling_price' => $oldPrice],
                        ['selling_price' => $product->selling_price],
                    );
                }

                if ($newPath !== null && $oldPath !== null) {
                    DB::afterCommit(fn () => $this->images->delete($oldPath));
                }

                return $product->refresh();
            });
        } catch (Throwable $e) {
            $this->images->delete($newPath);

            throw $e;
        }
    }
}
