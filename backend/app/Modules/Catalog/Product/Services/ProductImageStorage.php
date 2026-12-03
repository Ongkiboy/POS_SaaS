<?php

namespace App\Modules\Catalog\Product\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Disk mengikuti config('filesystems.default'): local saat dev, s3/Supabase di staging.
 */
final class ProductImageStorage
{
    public function store(UploadedFile $file): string
    {
        $path = $file->store('products', $this->disk());

        if ($path === false) {
            throw new RuntimeException('Gagal menyimpan gambar produk.');
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk($this->disk())->delete($path);
        }
    }

    private function disk(): string
    {
        $disk = config('filesystems.default');

        return is_string($disk) ? $disk : 'local';
    }
}
