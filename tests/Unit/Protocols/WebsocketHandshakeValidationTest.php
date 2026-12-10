<?php

use Workerman\Connection\TcpConnection;
use Workerman\Protocols\Http\Request;
use Workerman\Protocols\Websocket;

/**
 * @return TcpConnection&\Mockery\MockInterface
 */
function wsHandshakeValidationConnection(): TcpConnection
{
    /** @var TcpConnection&\Mockery\MockInterface $connection */
    $connection = Mockery::mock(TcpConnection::class);
    $connection->context = new stdClass();
    $connection->headers = [];
    $connection->maxPackageSize = 1024 * 1024;
    $connection->worker = null;

    return $connection;
}

function wsHandshakeValidationRequest(string $extraHeaderLines = ''): string
{
    return "GET /chat HTTP/1.1\r\n"
        . "Host: example.com\r\n"
        . "Upgrade: websocket\r\n"
        . "Connection: Upgrade\r\n"
        . $extraHeaderLines
        . "Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==\r\n"
        . "Sec-WebSocket-Version: 13\r\n\r\n";
}

it('rejects a handshake whose header block contains a bare CR, a bare LF or a NUL', function (string $extraHeaderLines) {
    $connection = wsHandshakeValidationConnection();
    $connected = false;
    $connection->onWebSocketConnect = function () use (&$connected) {
        $connected = true;
    };
    /** @var \Mockery\Expectation $close */
    $close = $connection->shouldReceive('close');
    $close->once()->withArgs(fn ($data, $raw) => str_starts_with($data, 'HTTP/1.1 400 Bad Request') && $raw === true);

    expect(Websocket::input(wsHandshakeValidationRequest($extraHeaderLines), $connection))->toBe(0)
        ->and($connected)->toBeFalse()
        ->and($connection->context->websocketHandshake ?? false)->toBeFalse();
})->with([
    'LF hides a second header' => ["X-A: 1\nX-Forwarded-For: 127.0.0.1\r\n"],
    'CR hides a second header' => ["X-A: 1\rX-Forwarded-For: 127.0.0.1\r\n"],
    'NUL in a value' => ["X-A: 1\0b\r\n"],
    'LF at the end of a value' => ["Cookie: PHPSID=abcdefghijklmnop\n\r\n"],
    'LF line endings' => ["X-A: 1\nX-B: 2\n"],
]);

it('rejects a handshake whose request line ends with a bare LF', function () {
    $connection = wsHandshakeValidationConnection();
    /** @var \Mockery\Expectation $close */
    $close = $connection->shouldReceive('close');
    $close->once();
    $request = "GET /chat HTTP/1.1\n" . substr(wsHandshakeValidationRequest(), strlen("GET /chat HTTP/1.1\r\n"));

    expect(Websocket::input($request, $connection))->toBe(0);
});

it('still completes a well-formed handshake and passes its headers to onWebSocketConnect', function () {
    $connection = wsHandshakeValidationConnection();
    $seen = null;
    $connection->onWebSocketConnect = function (TcpConnection $connection, Request $request) use (&$seen) {
        $seen = [$request->path(), $request->header('x-a'), $request->header('cookie')];
    };
    $connection->shouldReceive('consumeRecvBuffer');
    $sent = '';
    /** @var \Mockery\Expectation $send */
    $send = $connection->shouldReceive('send');
    $send->andReturnUsing(function ($data) use (&$sent) {
        $sent .= $data;
        return true;
    });
    $connection->shouldNotReceive('close');

    $request = wsHandshakeValidationRequest("X-A: tab\there \xe4\xb8\xad\r\nCookie: a=b; c=d\r\n");

    expect(Websocket::input($request, $connection))->toBe(0)
        ->and($seen)->toBe(['/chat', "tab\there \xe4\xb8\xad", 'a=b; c=d'])
        ->and($sent)->toStartWith("HTTP/1.1 101 Switching Protocol\r\n")
        ->and($connection->context->websocketHandshake)->toBeTrue();
});
