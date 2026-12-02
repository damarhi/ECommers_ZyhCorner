<?php

use App\Models\Pesanan;
use App\Models\Produk;
use Illuminate\Support\Facades\DB;
use Tests\Integration\Support\IntegrationEnvironment;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$channel = null;
$app = null;

try {
    $app = IntegrationEnvironment::application();
    IntegrationEnvironment::assertSafeConnection(DB::connection());
    $order = Pesanan::findOrFail((int) ($argv[4] ?? 0));
    $operation = $argv[3] ?? '';
    if (!in_array($operation, ['reduce', 'restore'], true)) {
        throw new RuntimeException('Unsupported stock worker operation.');
    }

    $channel = stream_socket_client($argv[1], $errorCode, $errorMessage, 3);
    if ($channel === false) {
        throw new RuntimeException('Cannot connect to the stock-worker barrier.');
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
        throw new RuntimeException('The stock-worker start barrier was not released.');
    }

    try {
        if ($operation === 'reduce') {
            Produk::reduceStockForOrder($order);
        } else {
            Produk::restoreStockForOrder($order);
        }
        $send(['event' => 'result', 'outcome' => 'committed']);
    } catch (DomainException $error) {
        $send(['event' => 'result', 'outcome' => 'rejected', 'exception' => $error::class, 'message' => $error->getMessage()]);
    }
} catch (Throwable $error) {
    // Never print a connection exception or a DSN containing credentials.
    fwrite(STDERR, 'Stock worker failed before completing its operation ('.$error::class.").\n");
    exit(1);
} finally {
    if (is_resource($channel)) {
        fclose($channel);
    }
    if ($app !== null) {
        $app['db']->disconnect();
    }
}
