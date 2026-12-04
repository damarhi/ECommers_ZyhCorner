<?php

namespace App\Support;

final class GambarItemPesanan
{
    public static function url(?string $path): string
    {
        if ($path === null || trim($path) === '') {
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
