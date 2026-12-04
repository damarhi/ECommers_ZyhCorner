<?php

use App\Models\Pengguna;
use Illuminate\Contracts\Http\Kernel;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Integration\Support\IntegrationEnvironment;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$channel = null;
$app = null;
try {
    $app = IntegrationEnvironment::application();
    IntegrationEnvironment::assertSafeConnection(DB::connection());
    config(['filesystems.disks.public.root' => $argv[6]]);
    Carbon::setTestNow($argv[7]);
    CarbonImmutable::setTestNow($argv[7]);
    Mail::fake();
    Auth::guard('web')->setUser(Pengguna::findOrFail((int) $argv[5]));
    $operation = $argv[3];
    $orderId = (int) $argv[4];
    $route = match ($operation) {
        'confirm' => 'orders.confirm-proof',
        'confirm-alias' => 'orders.confirmProof',
        'reject' => 'orders.reject-proof',
        'reject-alias' => 'orders.rejectProof',
        'webhook' => 'midtrans.callback',
        'poll' => 'order.checkPayment',
        'expire' => 'dashboard',
        'cancel' => 'order.cancel',
        'upload' => 'order.upload.proof',
        'admin-update' => 'orders.update',
        default => throw new RuntimeException('Unsupported proof operation.'),
    };
    $session = $app['session']->driver();
    $session->start();
    $session->regenerateToken();
    $parameters = match ($operation) {
        'reject', 'reject-alias' => ['alasan_penolakan' => 'Concurrent rejected proof'],
        'admin-update' => ['payment_status' => 'Pending', 'order_status' => 'menunggu konfirmasi'],
        default => [],
    };
    if (in_array($operation, ['webhook', 'poll'], true)) {
        config(['services.midtrans.server_key' => 'SB-proof-race-key']);
        if ($operation === 'webhook') {
            $parameters = ['order_id' => 'DB-PROOF-GATEWAY', 'status_code' => '200', 'gross_amount' => '12500.00', 'transaction_status' => 'settlement', 'payment_type' => 'qris'];
            $parameters['signature_key'] = hash('sha512', $parameters['order_id'].$parameters['status_code'].$parameters['gross_amount'].'SB-proof-race-key');
        } else {
            Http::fake(['*' => Http::response(['transaction_status' => 'settlement', 'gross_amount' => '12500.00'])]);
        }
    }
    $files = $operation === 'upload' ? ['payment_proof' => UploadedFile::fake()->image('race.jpg')] : [];
    $method = in_array($operation, ['expire', 'poll'], true) ? 'GET' : ($operation === 'admin-update' ? 'PUT' : 'POST');
    $request = Request::create(route($route, $orderId), $method, $parameters, [], $files, [
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_CSRF_TOKEN' => $session->token(),
    ]);
    $kernel = $app->make(Kernel::class);
    $channel = stream_socket_client($argv[1], $errorCode, $errorMessage, 3);
    if ($channel === false) {
        throw new RuntimeException('Cannot connect to the proof-worker barrier.');
    }
    stream_set_timeout($channel, 5);
    $send = static function (array $message) use ($channel): void {
        fwrite($channel, json_encode($message, JSON_THROW_ON_ERROR)."\n");
        fflush($channel);
    };
    $send(['event' => 'ready', 'token' => $argv[2], 'connection_id' => (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id]);
    if (fgets($channel) !== "run\n") {
        throw new RuntimeException('Proof worker start barrier was not released.');
    }
    $response = $kernel->handle($request);
    $send(['event' => 'result', 'status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true)]);
    $kernel->terminate($request, $response);
} catch (Throwable $error) {
    fwrite(STDERR, 'Proof worker failed ('.$error::class.").\n");
    exit(1);
} finally {
    if (is_resource($channel)) {
        fclose($channel);
    }
    if ($app !== null) {
        $app['db']->disconnect();
    }
}
