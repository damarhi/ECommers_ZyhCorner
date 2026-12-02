<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$runtime = getenv('ZYH_BROWSER_RUNTIME');
if (!is_string($runtime) || !str_starts_with(basename($runtime), 'zyh-corner-playwright-')) {
    http_response_code(500);
    exit('Missing isolated browser runtime');
}
// Serve real public assets read-only, but never expose local uploads or PHP sources.
$storageRequest = str_starts_with($uri, '/storage/');
$base = $storageRequest ? $runtime . '/storage/app/public' : $root . '/public';
$candidate = realpath($base . '/' . ($storageRequest ? substr($uri, 9) : ltrim($uri, '/')));
$basePath = realpath($base);
if ($candidate && $basePath && is_file($candidate)
    && str_starts_with(strtolower(str_replace('\\', '/', $candidate)), strtolower(str_replace('\\', '/', $basePath)) . '/')
    && !preg_match('/\.(php|phtml|phar)$/i', $candidate)
    && !str_starts_with($uri, '/storage/../')) {
    $extension = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
    $types = ['js' => 'application/javascript', 'css' => 'text/css', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'json' => 'application/json'];
    header('Content-Type: ' . ($types[$extension] ?? 'application/octet-stream'));
    readfile($candidate);
    return;
}
if ($storageRequest) {
    http_response_code(404);
    exit;
}
$app = require __DIR__ . '/bootstrap.php';
$app->make(\Illuminate\Foundation\Vite::class)->useHotFile($runtime . '/no-vite-dev-server');
$app->handleRequest(\Illuminate\Http\Request::capture());
