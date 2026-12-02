<?php

namespace App\Support;

use App\Models\Produk;

final class OrderItemImage
{
    public static function url(array $item, ?Produk $product = null): string
    {
        $path = $item['image'] ?? null;
        if (!is_string($path) || trim($path) === '') {
            $path = $item['img'] ?? null;
        }
        if (!is_string($path) || trim($path) === '') {
            $product ??= Produk::find($item['id'] ?? null);
            $path = $product?->foto_1;
        }
        if (!is_string($path) || trim($path) === '') {
            return asset('image/logo_circle.png');
        }
        if (str_starts_with($path, 'https://') || str_starts_with($path, 'http://')) {
            $parts = parse_url($path);
            $host = strtolower($parts['host'] ?? '');
            $assetPath = $parts['path'] ?? '';
            if (!in_array($host, ['localhost', '127.0.0.1', '::1'], true)
                || !str_starts_with($assetPath, '/storage/')) {
                return $path;
            }
            $path = $assetPath;
        }
        $path = ltrim($path, '/');
        $assetPath = str_starts_with($path, 'storage/') || str_starts_with($path, 'image/') ? $path : 'storage/'.$path;
        if (str_starts_with($assetPath, 'storage/')
            && !\Illuminate\Support\Facades\Storage::disk('public')->exists(substr($assetPath, 8))) {
            return asset('image/logo_circle.png');
        }
        return asset($assetPath);
    }
}
