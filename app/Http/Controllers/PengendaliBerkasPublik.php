<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PengendaliBerkasPublik extends Controller
{
    private const ALLOWED_MIME_TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
    ];

    /**
     * Serve safe image files from the public storage disk when symlink public/storage is unavailable.
     */
    public function show(string $path): StreamedResponse
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
            abort(404);
        }

        $normalizedPath = ltrim($path, '/');
        if ($normalizedPath === '') {
            abort(404);
        }

        foreach (explode('/', $normalizedPath) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                abort(404);
            }
        }

        $extension = strtolower(pathinfo($normalizedPath, PATHINFO_EXTENSION));
        $mimeType = self::ALLOWED_MIME_TYPES[$extension] ?? null;
        if ($mimeType === null) {
            abort(404);
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($normalizedPath)) {
            abort(404);
        }

        return $disk->response($normalizedPath, null, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
