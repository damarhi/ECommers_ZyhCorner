<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        // RefreshDatabase runs before setUp returns: reject unsafe connections here.
        if (! $app->environment('testing')
            || $app['config']->get('database.default') !== 'sqlite'
            || $app['config']->get('database.connections.sqlite.database') !== ':memory:'
            || ! empty($app['config']->get('database.connections.sqlite.url'))) {
            throw new RuntimeException('HTTP tests require the isolated SQLite :memory: database.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'cache.default' => 'array',
            'services.biteship.api_key' => '',
            'services.midtrans.server_key' => '',
            'services.brevo.api_key' => '',
            'services.google.client_id' => '',
            'services.google.client_secret' => '',
            'services.notifications.kasir_email' => '',
            'services.notifications.admin_email' => '',
        ]);
    }
}
