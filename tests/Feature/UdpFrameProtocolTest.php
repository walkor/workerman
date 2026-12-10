<?php

use Symfony\Component\Process\PhpProcess;

$process = null;
beforeAll(function () use (&$process) {
    $process = new PhpProcess(<<<'PHP'
        <?php
        use Workerman\Protocols\Frame;
        use Workerman\Worker;

        require './vendor/autoload.php';

        if(!defined('STDIN')) define('STDIN', fopen('php://stdin', 'r'));
        if(!defined('STDOUT')) define('STDOUT', fopen('php://stdout', 'w'));
        if(!defined('STDERR')) define('STDERR', fopen('php://stderr', 'w'));

        $server = new Worker('udp://127.0.0.1:8084');
        $server->protocol = Frame::class;
        $server->onMessage = function ($connection, $data) {
            $connection->send('received: ' . $data);
        };

        Worker::$pidFile = sprintf('%s/test-udp-frame-server.pid', sys_get_temp_dir());
        Worker::$logFile = sprintf('%s/test-udp-frame-server.log', sys_get_temp_dir());
        Worker::$command = 'start';
        Worker::runAll();
        PHP);
    $process->start();
    // Wait until the worker answers instead of sleeping a fixed time: startup time varies with the loaded extensions.
    $deadline = microtime(true) + 5;
    while (microtime(true) < $deadline && udpFrameFeatureExchange(pack('N', 8) . 'ping', 1) === []) {
        usleep(50000);
    }
});

afterAll(function () use (&$process) {
    $process->stop();
});

/**
 * Send one datagram and collect the replies that arrive within the timeout.
 *
 * @return list<string>
 */
function udpFrameFeatureExchange(string $datagram, int $expectedReplies): array
{
    $socket = stream_socket_client('udp://127.0.0.1:8084', $errno, $errstr, 1);
    stream_set_blocking($socket, false);
    fwrite($socket, $datagram);
    $replies = [];
    $start = microtime(true);
    // When no reply is expected, wait the whole window to prove none comes.
    while (microtime(true) - $start < 0.5 && ($expectedReplies === 0 || count($replies) < $expectedReplies)) {
        $chunk = @stream_socket_recvfrom($socket, 1024);
        if ($chunk !== false && $chunk !== '') {
            $replies[] = $chunk;
            continue;
        }
        usleep(20000);
    }
    fclose($socket);

    return $replies;
}

it('delivers frames received over udp', function () {
    expect(udpFrameFeatureExchange(pack('N', 9) . 'xiami', 1))->toBe([pack('N', 19) . 'received: xiami'])
        ->and(udpFrameFeatureExchange(pack('N', 5) . 'a' . pack('N', 5) . 'b', 2))
        ->toBe([pack('N', 15) . 'received: a', pack('N', 15) . 'received: b']);
})->skipOnWindows();

it('drops a datagram whose frame length is invalid instead of delivering part of it', function (string $datagram) {
    expect(udpFrameFeatureExchange($datagram, 0))->toBe([])
        // The worker keeps serving afterwards.
        ->and(udpFrameFeatureExchange(pack('N', 6) . 'ok', 1))->toBe([pack('N', 16) . 'received: ok']);
})->with([
    'length 0' => ["\0\0\0\0junk"],
    'length 2' => ["\0\0\0\2junk"],
    'length 3' => ["\0\0\0\3junk"],
])->skipOnWindows();
