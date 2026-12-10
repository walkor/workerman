<?php

use Symfony\Component\Process\PhpProcess;

$serverCode = file_get_contents(__DIR__ . '/Stub/WebsocketServer.php');
$clientCode = file_get_contents(__DIR__ . '/Stub/WebsocketClient.php');

it('tests websocket connection', function () use ($serverCode, $clientCode) {
    $serverProcess = new PhpProcess(str_replace(subject: $serverCode, search: '//%action%', replace: <<<PHP
        \$worker->onWebSocketConnect = function () {
            echo "connected";
        };
        \$worker->onMessage = function () {};
    PHP));
    $serverProcess->start();
    usleep(600000);

    $clientProcess = new PhpProcess(str_replace(subject: $clientCode, search: '//%action%', replace: <<<PHP
        \$con->onWebSocketConnect = function(AsyncTcpConnection \$con) {
            \$con->send('connect');
        };
    PHP));
    $clientProcess->start();
    usleep(600000);

    try {
        expect(getNonFrameOutput($serverProcess->getOutput()))->toBe('connected')
            ->and(getNonFrameOutput($clientProcess->getOutput()))->toBe('');
    } finally {
        $serverProcess->stop();
        $clientProcess->stop();
    }
});

it('tests server and client sending and receiving messages', function () use ($serverCode, $clientCode) {
    $serverProcess = new PhpProcess(str_replace(subject: $serverCode, search: '//%action%', replace: <<<PHP
        \$worker->onMessage = function (TcpConnection \$connection, \$data) {
            echo \$data;
            \$connection->send('Hi');
        };
    PHP));
    $serverProcess->start();
    usleep(600000);

    $clientProcess = new PhpProcess(str_replace(subject: $clientCode, search: '//%action%', replace: <<<PHP
        \$con->onWebSocketConnect = function(AsyncTcpConnection \$con) {
            \$con->send('Hello Chance');
        };
        \$con->onMessage = function(\$con, \$data) {
            echo \$data;
        };
    PHP));
    $clientProcess->start();
    usleep(600000);

    try {
        expect(getNonFrameOutput($serverProcess->getOutput()))->toBe('Hello Chance')
            ->and(getNonFrameOutput($clientProcess->getOutput()))->toBe('Hi');
    } finally {
        $serverProcess->stop();
        $clientProcess->stop();
    }
});

it('tests server close connection', function () use ($serverCode, $clientCode) {
    $serverProcess = new PhpProcess(str_replace(subject: $serverCode, search: '//%action%', replace: <<<PHP
        \$worker->onWebSocketConnect = function (TcpConnection \$connection) {
            echo 'close connection';
            \$connection->close();
        };
        \$worker->onMessage = function () {};
    PHP));
    $serverProcess->start();
    usleep(600000);

    $clientProcess = new PhpProcess(str_replace(subject: $clientCode, search: '//%action%', replace: <<<PHP
        \$con->onWebSocketConnect = function(AsyncTcpConnection \$con) {
            \$con->send('connect');
        };
        \$con->onClose = function () {
            echo 'closed';
        };
    PHP));
    $clientProcess->start();
    usleep(600000);

    try {
        expect(getNonFrameOutput($serverProcess->getOutput()))->toBe('close connection')
            ->and(getNonFrameOutput($clientProcess->getOutput()))->toBe('closed');
    } finally {
        $serverProcess->stop();
        $clientProcess->stop();
    }
});

it('tests client close connection', function () use ($serverCode, $clientCode) {
    $serverProcess = new PhpProcess(str_replace(subject: $serverCode, search: '//%action%', replace: <<<PHP
        \$worker->onMessage = function () {};
        \$worker->onClose = function () {
            echo 'closed';
        };
    PHP));
    $serverProcess->start();
    usleep(600000);

    $clientProcess = new PhpProcess(str_replace(subject: $clientCode, search: '//%action%', replace: <<<PHP
        \$con->onWebSocketConnect = function(AsyncTcpConnection \$con) {
            \$con->send('connect');
            echo 'close connection';
            \$con->close();
        };
    PHP));
    $clientProcess->start();
    usleep(600000);

    try {
        expect(getNonFrameOutput($serverProcess->getOutput()))->toBe('closed')
            ->and(getNonFrameOutput($clientProcess->getOutput()))->toBe('close connection');
    } finally {
        $serverProcess->stop();
        $clientProcess->stop();
    }
});

it('survives a buffer full of control frames and still answers', function (string $flood, string $expectedReply) use ($serverCode) {
    $serverProcess = new PhpProcess(str_replace(subject: $serverCode, search: '//%action%', replace: <<<PHP
        \$worker->onMessage = function (TcpConnection \$connection, \$data) {
            \$connection->send(\$data . ' ' . (memory_get_peak_usage() < 64 * 1024 * 1024 ? 'small' : 'large'));
        };
    PHP));
    $serverProcess->start();
    usleep(600000);

    try {
        $socket = stream_socket_client('tcp://127.0.0.1:8081', $errno, $errstr, 2);
        stream_set_timeout($socket, 3);
        fwrite($socket, "GET / HTTP/1.1\r\nHost: a\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
            . "Sec-WebSocket-Version: 13\r\nSec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==\r\n\r\n");
        $handshake = '';
        while (!str_contains($handshake, "\r\n\r\n") && ($chunk = fread($socket, 4096))) {
            $handshake .= $chunk;
        }
        // One write that fits a single read on the server, then a masked text frame.
        fwrite($socket, $flood . "\x81\x85\x00\x00\x00\x00alive");
        $reply = '';
        while (strlen($reply) < strlen($expectedReply) && ($chunk = fread($socket, 4096))) {
            $reply .= $chunk;
        }
        fclose($socket);

        expect($handshake)->toContain('101 Switching Protocol')
            ->and($reply)->toBe($expectedReply)
            ->and($serverProcess->isRunning())->toBeTrue();
    } finally {
        $serverProcess->stop();
    }
})->with([
    'pong frames' => [str_repeat("\x8a\x80\x00\x00\x00\x00", 14000), "\x81\x0balive small"],
    // The 14000 fragments add up to one empty message, which is answered before the text frame.
    'empty fragments' => [
        "\x01\x80\x00\x00\x00\x00" . str_repeat("\x00\x80\x00\x00\x00\x00", 13998) . "\x80\x80\x00\x00\x00\x00",
        "\x81\x06 small\x81\x0balive small",
    ],
])->skipOnWindows();

it('keeps the client alive when the server sends a buffer full of control frames', function () use ($serverCode, $clientCode) {
    $serverProcess = new PhpProcess(str_replace(subject: $serverCode, search: '//%action%', replace: <<<PHP
        \$worker->onMessage = function (TcpConnection \$connection) {
            // Raw frames: 14000 empty pongs, then the text frame "hello".
            \$connection->send(str_repeat("\\x8a\\x00", 14000) . "\\x81\\x05hello", true);
        };
    PHP));
    $serverProcess->start();
    usleep(600000);

    $clientProcess = new PhpProcess(str_replace(subject: $clientCode, search: '//%action%', replace: <<<PHP
        \$con->onWebSocketConnect = function(AsyncTcpConnection \$con) {
            \$con->send('go');
        };
        \$con->onMessage = function(\$con, \$data) {
            echo \$data, ' ', memory_get_peak_usage() < 64 * 1024 * 1024 ? 'small' : 'large';
        };
    PHP));
    $clientProcess->start();
    usleep(900000);

    try {
        expect(getNonFrameOutput($clientProcess->getOutput()))->toBe('hello small')
            ->and($clientProcess->isRunning())->toBeTrue();
    } finally {
        $serverProcess->stop();
        $clientProcess->stop();
    }
})->skipOnWindows();
