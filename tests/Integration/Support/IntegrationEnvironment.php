<?php

namespace Tests\Integration\Support;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class IntegrationEnvironment
{
    private static ?array $connection = null;

    public static function configure(): void
    {
        if (self::$connection !== null) {
            return;
        }

        $values = [];
        foreach (['CONNECTION', 'HOST', 'PORT', 'DATABASE', 'USERNAME', 'PASSWORD', 'RESET'] as $suffix) {
            $name = 'DB_INTEGRATION_'.$suffix;
            $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);
            if ($value === false || !is_string($value) || ($value === '' && $suffix !== 'PASSWORD')) {
                throw new RuntimeException('Set '.$name.' explicitly before running phpunit.integration.xml; application DB settings are never inherited.');
            }
            $values[$suffix] = $value;
        }

        if ($values['CONNECTION'] !== 'mysql') {
            throw new RuntimeException('This lane requires the deployment MySQL engine, not SQLite or MariaDB.');
        }
        if (!preg_match('/\A[a-zA-Z0-9_]+_testing\z/D', $values['DATABASE'])) {
            throw new RuntimeException('DB_INTEGRATION_DATABASE must be a dedicated database ending in _testing.');
        }
        if ($values['RESET'] !== '1') {
            throw new RuntimeException('DB_INTEGRATION_RESET=1 is required to authorize rebuilding only the dedicated _testing database.');
        }
        if (!ctype_digit($values['PORT']) || (int) $values['PORT'] < 1 || (int) $values['PORT'] > 65535) {
            throw new RuntimeException('DB_INTEGRATION_PORT must be a valid TCP port.');
        }
        if (!extension_loaded('pdo_mysql') || !function_exists('proc_open')) {
            throw new RuntimeException('The MySQL integration lane requires pdo_mysql and proc_open.');
        }

        self::$connection = [
            'driver' => 'mysql',
            'url' => null,
            'host' => $values['HOST'],
            'port' => $values['PORT'],
            'database' => $values['DATABASE'],
            'username' => $values['USERNAME'],
            'password' => $values['PASSWORD'],
            'unix_socket' => '',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => 'InnoDB',
            'options' => [\PDO::ATTR_TIMEOUT => 3],
        ];

        foreach ([
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_KEY' => 'base64:'.base64_encode(str_repeat('i', 32)),
            'APP_CONFIG_CACHE' => __DIR__.'/integration-config-cache-disabled.php',
            'APP_MAINTENANCE_DRIVER' => 'file',
            'DB_CONNECTION' => 'mysql',
            'DB_URL' => '',
            'DB_HOST' => $values['HOST'],
            'DB_PORT' => $values['PORT'],
            'DB_DATABASE' => $values['DATABASE'],
            'DB_USERNAME' => $values['USERNAME'],
            'DB_PASSWORD' => $values['PASSWORD'],
            'DB_SOCKET' => '',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'LOG_CHANNEL' => 'null',
            'BROADCAST_CONNECTION' => 'null',
        ] as $name => $value) {
            putenv($name.'='.$value);
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
    }

    public static function application(): Application
    {
        self::configure();
        $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
        // Never load .env, .env.testing, or cached application credentials.
        $app->useEnvironmentPath(__DIR__);
        $app->loadEnvironmentFrom('integration-environment-disabled');
        if ($app->configurationIsCached()) {
            throw new RuntimeException('Cached configuration is forbidden in the database integration lane.');
        }
        $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app): void {
            $app['config']->set([
                'app.env' => 'testing',
                'app.debug' => false,
                'database.default' => 'integration',
                'database.connections' => ['integration' => self::$connection],
                'cache.default' => 'array',
                'session.driver' => 'array',
                'queue.default' => 'sync',
                'mail.default' => 'array',
                'logging.default' => 'null',
                'services.biteship.api_key' => '',
                'services.midtrans.server_key' => '',
                'services.brevo.api_key' => '',
                'services.google.client_id' => '',
                'services.google.client_secret' => '',
                'services.notifications.admin_email' => '',
                'services.notifications.kasir_email' => '',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();
        Http::preventStrayRequests();

        return $app;
    }

    public static function assertSafeConnection(Connection $connection): void
    {
        self::configure();
        $configured = $connection->getConfig();
        if ($configured['driver'] !== 'mysql' || !empty($configured['url'])
            || $configured['database'] !== self::$connection['database']) {
            throw new RuntimeException('Refusing a database connection outside the explicitly selected _testing database.');
        }

        try {
            $server = $connection->selectOne('SELECT DATABASE() AS selected_database, VERSION() AS version, @@performance_schema AS performance_schema');
        } catch (Throwable) {
            throw new RuntimeException('Cannot connect to the explicit integration database. Check its existence and the DB_INTEGRATION_* credentials; no application database was used.');
        }
        if ($server->selected_database !== self::$connection['database']) {
            throw new RuntimeException('Selected database does not match DB_INTEGRATION_DATABASE; no schema operations are permitted.');
        }
        if (stripos($server->version, 'mariadb') !== false || version_compare($server->version, '8.0.1', '<')) {
            throw new RuntimeException('This lane requires MySQL 8 with performance_schema.data_lock_waits for observed row-lock synchronization.');
        }
        if ((int) $server->performance_schema !== 1) {
            throw new RuntimeException('Enable performance_schema on the dedicated MySQL server to observe real lock waits.');
        }
        try {
            $connection->select('SELECT REQUESTING_THREAD_ID, BLOCKING_THREAD_ID FROM performance_schema.data_lock_waits LIMIT 0');
            $connection->select('SELECT THREAD_ID, PROCESSLIST_ID FROM performance_schema.threads LIMIT 0');
        } catch (Throwable) {
            throw new RuntimeException('The integration account needs SELECT on performance_schema.data_lock_waits and performance_schema.threads.');
        }
        $connection->statement('SET SESSION innodb_lock_wait_timeout = 4');
        $connection->statement('SET SESSION lock_wait_timeout = 4');
    }
}
