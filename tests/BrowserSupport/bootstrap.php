<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

$root = dirname(__DIR__, 2);
$runtime = getenv('ZYH_BROWSER_RUNTIME');
$marker = 'zyh-corner-playwright-';
if (!is_string($runtime) || !str_starts_with(basename($runtime), $marker) || is_link($runtime)) {
    throw new RuntimeException('Browser runtime must be a dedicated zyh-corner-playwright-* temporary directory.');
}
$canonicalRuntime = realpath($runtime);
$canonicalTemp = realpath(sys_get_temp_dir());
if ($canonicalRuntime === false || $canonicalTemp === false || !is_dir($canonicalRuntime)
    || !str_starts_with(basename($canonicalRuntime), $marker)
    || strcasecmp(dirname($canonicalRuntime), $canonicalTemp) !== 0) {
    throw new RuntimeException('Refusing browser runtime outside the direct system temporary directory.');
}
$runtime = str_replace('\\', '/', $canonicalRuntime);
if (!extension_loaded('pdo_sqlite')) {
    throw new RuntimeException('Browser tests require PHP pdo_sqlite.');
}

// Set every side-effect boundary before Laravel can read local configuration.
$environment = [
    'APP_ENV' => 'browser', // NOT testing: the real CSRF middleware must execute.
    'APP_DEBUG' => 'true',
    'APP_KEY' => 'base64:' . base64_encode(str_repeat('browser-fixture-', 2)),
    'APP_URL' => 'http://127.0.0.1:' . (getenv('ZYH_BROWSER_PORT') ?: '8765'),
    'APP_CONFIG_CACHE' => $runtime . '/config.php',
    'APP_ROUTES_CACHE' => $runtime . '/routes.php',
    'APP_EVENTS_CACHE' => $runtime . '/events.php',
    'APP_SERVICES_CACHE' => $runtime . '/services.php',
    'APP_PACKAGES_CACHE' => $runtime . '/packages.php',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => $runtime . '/browser.sqlite',
    'DB_URL' => '',
    'DATABASE_URL' => '',
    'DB_FOREIGN_KEYS' => 'true',
    'SESSION_DRIVER' => 'file',
    'SESSION_COOKIE' => 'zyh_browser_session',
    'SESSION_DOMAIN' => '',
    'SESSION_SECURE_COOKIE' => 'false',
    'CACHE_STORE' => 'file',
    'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array',
    'LOG_CHANNEL' => 'single',
    'BITESHIP_API_KEY' => 'browser-biteship-fixture-only',
    'MIDTRANS_SERVER_KEY' => 'SB-browser-fixture-only',
    'MIDTRANS_CLIENT_KEY' => 'SB-browser-fixture-only',
    'MIDTRANS_IS_PRODUCTION' => 'false',
    'MAIL_FROM_ADDRESS' => 'store@example.test',
    'GOOGLE_CLIENT_ID' => 'browser-google-client-only',
    'GOOGLE_CLIENT_SECRET' => 'browser-google-secret-only',
    'GOOGLE_REDIRECT_URL' => 'http://127.0.0.1:' . (getenv('ZYH_BROWSER_PORT') ?: '8765') . '/auth/google/callback',
    'KASIR_NOTIFICATION_EMAIL' => '',
    'ADMIN_NOTIFICATION_EMAIL' => '',
];
foreach ($environment as $key => $value) {
    putenv($key . '=' . $value);
    $_ENV[$key] = $_SERVER[$key] = $value;
}
foreach (['framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'app/public', 'app/private'] as $directory) {
    $path = $runtime . '/storage/' . $directory;
    if (!is_dir($path) && !mkdir($path, 0777, true) && !is_dir($path)) {
        throw new RuntimeException('Cannot create isolated browser storage: ' . $path);
    }
}
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
if (preg_match('/^[A-Za-z]:\//', $runtime)) {
    $app->addAbsoluteCachePathPrefix(substr($runtime, 0, 3));
}
$app->useStoragePath($runtime . '/storage');
$app->loadEnvironmentFrom('.env.browser-fixture-does-not-exist');
$app->make(Kernel::class)->bootstrap();
if ($app->environment() !== 'browser' || $app->runningUnitTests()
    || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== $runtime . '/browser.sqlite'
    || config('database.connections.sqlite.url')) {
    throw new RuntimeException('Unsafe Laravel browser configuration; refusing to access database.');
}
config(['view.compiled' => $runtime . '/storage/framework/views']);
Http::preventStrayRequests();
// Provider transport simulations only; controllers, authentication, prices and stock stay real.
Http::fake([
    'https://api.biteship.com/v1/locations/areas*' => Http::response(['areas' => [
        ['id' => 'browser-area-home', 'name' => 'Browser Kerinci', 'administrative_division_level_2_name' => 'Pelalawan', 'administrative_division_level_1_name' => 'Riau', 'postal_code' => '28654'],
    ]]),
    'https://api.biteship.com/v1/rates/couriers' => Http::response(['pricing' => [
        ['courier_code' => 'gosend', 'courier_service_name' => 'Instant', 'price' => 18000],
        ['courier_code' => 'grab', 'courier_service_name' => 'Instant', 'price' => 20000],
        ['courier_code' => 'maxim', 'courier_service_name' => 'Instant', 'price' => 12000],
    ]]),
    'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response(['token' => 'browser-simulated-snap-token', 'redirect_url' => 'https://example.test/simulated-payment']),
    'https://api.sandbox.midtrans.com/v2/*/status' => Http::response(['transaction_status' => 'pending']),
    'https://oauth2.googleapis.com/token' => static function ($request) {
        $code = $request['code'];
        if (!in_array($code, ['browser-existing-customer', 'browser-new-customer', 'browser-admin'], true)) {
            return Http::response(['error' => 'invalid_grant'], 400);
        }
        return Http::response(['access_token' => $code, 'token_type' => 'Bearer']);
    },
    'https://www.googleapis.com/oauth2/v3/userinfo' => static function ($request) {
        $token = $request->header('Authorization')[0] ?? '';
        $profiles = [
            'Bearer browser-existing-customer' => ['sub' => 'browser-google-existing', 'email' => 'customer@example.test', 'name' => 'Browser Pelanggan'],
            'Bearer browser-new-customer' => ['sub' => 'browser-google-new', 'email' => 'google-new@example.test', 'name' => 'Browser Google Pelanggan'],
            'Bearer browser-admin' => ['sub' => 'browser-google-admin', 'email' => 'admin@example.test', 'name' => 'Browser Admin'],
        ];
        return isset($profiles[$token])
            ? Http::response($profiles[$token] + ['email_verified' => true])
            : Http::response(['error' => 'invalid_token'], 401);
    },
]);

Event::listen(MessageSent::class, static function (MessageSent $event) use ($runtime): void {
    // Capture the actual outgoing Laravel Mail message, never modify OTP records or sessions.
    $to = [];
    foreach ($event->message->getTo() as $address) {
        $to[] = ['email' => $address->getAddress(), 'name' => $address->getName()];
    }
    $message = json_encode([
        'to' => $to,
        'subject' => (string) $event->message->getSubject(),
        'htmlContent' => (string) $event->message->getHtmlBody(),
    ], JSON_THROW_ON_ERROR) . PHP_EOL;
    if (file_put_contents($runtime . '/mail-messages.jsonl', $message, FILE_APPEND | LOCK_EX) === false) {
        throw new RuntimeException('Cannot capture isolated mail transport.');
    }
});

return $app;
