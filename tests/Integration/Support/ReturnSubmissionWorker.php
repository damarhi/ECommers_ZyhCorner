<?php

namespace Tests\Integration\Support;

use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

final class ReturnSubmissionWorker
{
    private Process $process;

    /** @var resource|null */
    private $channel = null;

    private int $connectionId;

    private function __construct()
    {
    }

    public static function start(int $orderId, int $userId, string $now): self
    {
        $worker = new self;
        $server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        if ($server === false) {
            throw new RuntimeException('Cannot create the local return-worker synchronization socket.');
        }
        $token = bin2hex(random_bytes(16));
        $address = stream_socket_get_name($server, false);
        $worker->process = new Process([
            PHP_BINARY,
            __DIR__.'/return-submission-worker.php',
            'tcp://'.$address,
            $token,
            (string) $orderId,
            (string) $userId,
            $now,
        ], dirname(__DIR__, 3));
        $worker->process->setTimeout(8);
        $worker->process->start();

        try {
            $worker->channel = @stream_socket_accept($server, 5);
            if ($worker->channel === false) {
                $worker->channel = null;
                throw new RuntimeException('Return worker did not reach its ready barrier within five seconds: '.$worker->process->getErrorOutput());
            }
            stream_set_timeout($worker->channel, 5);
            $ready = $worker->receive();
            if (($ready['event'] ?? null) !== 'ready' || ($ready['token'] ?? null) !== $token) {
                throw new RuntimeException('Return worker failed its ready barrier.');
            }
            $worker->connectionId = (int) $ready['connection_id'];
        } catch (Throwable $error) {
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
            throw new RuntimeException('Cannot release the return-worker start barrier.');
        }
        fflush($this->channel);
    }

    public function result(): array
    {
        $result = $this->receive();
        $this->process->wait();
        if (!$this->process->isSuccessful() || ($result['event'] ?? null) !== 'result') {
            throw new RuntimeException('Return worker exited unsuccessfully: '.$this->process->getErrorOutput());
        }

        return $result;
    }

    public function close(): void
    {
        if (is_resource($this->channel)) {
            fclose($this->channel);
            $this->channel = null;
        }
        if (isset($this->process) && $this->process->isRunning()) {
            $this->process->stop(0);
        }
    }

    private function receive(): array
    {
        $line = fgets($this->channel);
        if ($line === false) {
            throw new RuntimeException('Return-worker synchronization timed out or disconnected.');
        }

        return json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    }
}
