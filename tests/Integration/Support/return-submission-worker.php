<?php

use App\Models\Pengguna;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Integration\Support\IntegrationEnvironment;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$channel = null;
$app = null;

try {
    $app = IntegrationEnvironment::application();
    IntegrationEnvironment::assertSafeConnection(DB::connection());
    Carbon::setTestNow($argv[5]);
    CarbonImmutable::setTestNow($argv[5]);
    Auth::guard('web')->setUser(Pengguna::findOrFail((int) $argv[4]));
    $request = Request::create(
        route('order.return.submit', ['id' => (int) $argv[3]], false),
        'POST',
        server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
        content: json_encode(['reason' => 'Concurrent damaged cake'], JSON_THROW_ON_ERROR),
    );
    $kernel = $app->make(Kernel::class);

    $channel = stream_socket_client($argv[1], $errorCode, $errorMessage, 3);
    if ($channel === false) {
        throw new RuntimeException('Cannot connect to the return-worker barrier.');
    }
    stream_set_timeout($channel, 5);
    $send = static function (array $message) use ($channel): void {
        fwrite($channel, json_encode($message, JSON_THROW_ON_ERROR)."\n");
        fflush($channel);
    };
    $send([
        'event' => 'ready',
        'token' => $argv[2],
        'connection_id' => (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id,
    ]);
    if (fgets($channel) !== "run\n") {
        throw new RuntimeException('The return-worker start barrier was not released.');
    }

    $response = $kernel->handle($request);
    $send([
        'event' => 'result',
        'status' => $response->getStatusCode(),
        'body' => json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR),
        'transaction_level' => DB::transactionLevel(),
    ]);
    $kernel->terminate($request, $response);
} catch (Throwable $error) {
    // Never print a connection exception or a DSN containing credentials.
    fwrite(STDERR, 'Return worker failed before completing its request ('.$error::class.").\n");
    exit(1);
} finally {
    if (is_resource($channel)) {
        fclose($channel);
    }
    if ($app !== null) {
        $app['db']->disconnect();
    }
}
