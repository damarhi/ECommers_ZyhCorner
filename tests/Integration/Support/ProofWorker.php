<?php

namespace Tests\Integration\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

final class ProofWorker
{
    private Process $process;

    /** @var resource|null */
    private $channel = null;

    private int $connectionId;

    public static function start(string $operation, int $orderId, int $actorId, string $storageRoot): self
    {
        $worker = new self;
        $server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        if ($server === false) {
            throw new RuntimeException('Cannot create proof-worker synchronization socket.');
        }
        $token = bin2hex(random_bytes(16));
        $address = stream_socket_get_name($server, false);
        $worker->process = new Process([
            PHP_BINARY, __DIR__.'/proof-worker.php', 'tcp://'.$address, $token,
            $operation, (string) $orderId, (string) $actorId, $storageRoot, now()->toDateTimeString(),
        ], dirname(__DIR__, 3));
        $worker->process->setTimeout(8);
        $worker->process->start();

        try {
            $worker->channel = @stream_socket_accept($server, 5);
            if ($worker->channel === false) {
                $worker->channel = null;
                throw new RuntimeException('Proof worker did not reach its ready barrier: '.$worker->process->getErrorOutput());
            }
            stream_set_timeout($worker->channel, 5);
            $message = $worker->receive();
            if (($message['event'] ?? null) !== 'ready' || ($message['token'] ?? null) !== $token) {
                throw new RuntimeException('Proof worker failed its ready barrier.');
            }
            $worker->connectionId = (int) $message['connection_id'];
        } catch (\Throwable $error) {
            $worker->close();
            throw $error;
        } finally {
            fclose($server);
        }

        return $worker;
    }

    public function connectionId(): int
    {
        return $this->connectionId;
    }

    public function run(): void
    {
        if (fwrite($this->channel, "run\n") !== 4) {
            throw new RuntimeException('Cannot release proof-worker start barrier.');
        }
        fflush($this->channel);
    }

    public function result(): array
    {
        $message = $this->receive();
        $this->process->wait();
        if (!$this->process->isSuccessful()) {
            throw new RuntimeException('Proof worker failed: '.$this->process->getErrorOutput());
        }
        if (($message['event'] ?? null) !== 'result') {
            throw new RuntimeException('Proof worker did not return a route response.');
        }

        return $message;
    }

    public function close(): void
    {
        if (is_resource($this->channel)) {
            fclose($this->channel);
            $this->channel = null;
        }
        if ($this->process->isRunning()) {
            $this->process->stop(0);
        }
    }

    private function receive(): array
    {
        $line = fgets($this->channel);
        if ($line === false) {
            throw new RuntimeException('Proof-worker synchronization timed out or disconnected.');
        }

        return json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    }
}
