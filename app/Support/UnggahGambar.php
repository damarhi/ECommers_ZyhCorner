<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class UnggahGambar
{
    public static function store(UploadedFile $file, string $directory, string $field, string $profile = 'photo'): string
    {
        $limit = $profile === 'banner' ? 5_000_000 : 1_000_000;
        $source = $file->getPathname();
        $info = @getimagesize($source);
        $extension = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_GIF => 'gif',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };
        if ($extension === null || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 20_000_000) {
            self::reject($field, 'Format atau dimensi gambar tidak didukung.');
        }

        $bytes = file_get_contents($source);
        if ($bytes === false) {
            throw new RuntimeException('Unable to read uploaded image.');
        }
        $animated = $extension === 'gif'
            || ($extension === 'png' && str_contains($bytes, 'acTL'))
            || ($extension === 'webp' && substr($bytes, 12, 4) === 'VP8X' && (ord($bytes[20] ?? "\0") & 2) !== 0);
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            self::reject($field, 'File gambar rusak atau tidak dapat dibaca.');
        }
        if (strlen($bytes) >= $limit) {
            if ($animated) {
                self::reject($field, 'Ukuran animasi melebihi batas. Unggah versi yang lebih kecil.');
            }
            [$bytes, $extension] = self::compress($image, $source, $extension, $limit, $field, $profile);
        }
        $path = $directory.'/'.Str::uuid().'.'.$extension;
        if (! Storage::disk('public')->put($path, $bytes)) {
            throw new RuntimeException('Unable to store uploaded image.');
        }

        return $path;
    }

    private static function compress(GdImage $image, string $source, string $extension, int $limit, string $field, string $profile): array
    {
        if ($extension === 'jpg' && function_exists('exif_read_data')) {
            $orientation = @exif_read_data($source)['Orientation'] ?? 1;
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imageflip($image, in_array($orientation, [2, 5, 7], true) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
            }
            $angle = match ($orientation) { 3 => 180, 7, 8 => 90, 5, 6 => -90, default => 0 };
            if ($angle !== 0) {
                $image = imagerotate($image, $angle, 0);
                if ($image === false) {
                    self::reject($field, 'Orientasi gambar tidak dapat diperbaiki.');
                }
            }
        }
        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        // Keep line art, transparency and payment text lossless when possible.
        if ($extension !== 'jpg') {
            $encoded = self::encode(static fn () => imagepng($image, null, 9));
            if ($encoded !== '' && strlen($encoded) < $limit) {
                return [$encoded, 'png'];
            }
        }

        $qualities = match ($profile) {
            'evidence' => $extension === 'jpg' ? [94, 90] : [],
            'banner' => [94, 90, 86],
            default => [90, 85, 80],
        };
        $scales = match ($profile) {
            'evidence' => [1],
            'banner' => [1, .9, .8],
            'avatar' => [1, .8, .6, .5],
            default => [1, .85, .72, .6],
        };
        foreach ($scales as $scale) {
            $candidate = $scale === 1 ? $image : imagescale($image, max(1, (int) round(imagesx($image) * $scale)), max(1, (int) round(imagesy($image) * $scale)));
            if ($candidate === false) {
                continue;
            }
            imagealphablending($candidate, false);
            imagesavealpha($candidate, true);
            foreach ($qualities as $quality) {
                $encoded = self::encode(static fn () => imagewebp($candidate, null, $quality));
                if ($encoded !== '' && strlen($encoded) < $limit) {
                    return [$encoded, 'webp'];
                }
            }
        }
        self::reject($field, 'Gambar tidak dapat diperkecil tanpa menurunkan kualitas terlalu jauh. Unggah versi yang lebih kecil.');
    }

    private static function encode(callable $encoder): string
    {
        ob_start();
        try {
            return $encoder() ? (string) ob_get_contents() : '';
        } finally {
            ob_end_clean();
        }
    }

    private static function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
