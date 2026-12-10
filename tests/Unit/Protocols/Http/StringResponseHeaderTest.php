<?php

use Workerman\Connection\TcpConnection;
use Workerman\Protocols\Http;

/**
 * @param array<string, mixed> $headers
 */
function stringResponseEncode(array $headers, string $body = 'hi'): string
{
    /** @var TcpConnection&\Mockery\MockInterface $connection */
    $connection = Mockery::mock(TcpConnection::class);
    $connection->headers = $headers;

    return Http::encode($body, $connection);
}

it('sends connection headers with a string response', function () {
    expect(stringResponseEncode(['X-A' => 'one', 'Set-Cookie' => ['a=1', 'b=2'], 'Content-Type' => 'text/plain']))
        ->toBe("HTTP/1.1 200 OK\r\nX-A: one\r\nSet-Cookie: a=1\r\nSet-Cookie: b=2\r\nConnection: keep-alive\r\nContent-Type: text/plain\r\nContent-Length: 2\r\n\r\nhi");
});

it('drops a connection header whose name or value would start a new header line', function (array $headers) {
    $response = stringResponseEncode($headers + ['X-Safe' => 'kept']);
    $head = substr($response, 0, strpos($response, "\r\n\r\n"));

    expect($head)->toBe("HTTP/1.1 200 OK\r\nX-Safe: kept\r\nConnection: keep-alive\r\nContent-Type: text/html;charset=utf-8\r\nContent-Length: 2")
        ->and(substr($response, -6))->toBe("\r\n\r\nhi");
})->with([
    'CRLF in a value' => [['Content-Language' => "en\r\nSet-Cookie: admin=1"]],
    'LF in a value' => [['Content-Language' => "en\nSet-Cookie: admin=1"]],
    'CR in a value' => [['Content-Language' => "en\rSet-Cookie: admin=1"]],
    'a blank line that would start the body' => [['Content-Language' => "en\r\n\r\n<script>alert(1)</script>"]],
    'CRLF in a list item' => [['Set-Cookie' => ["a=1\r\nX-Injected: 1"]]],
    'CRLF in the Content-Type' => [['Content-Type' => "text/plain\r\nSet-Cookie: admin=1"]],
    'CRLF in a name' => [["X-A\r\nSet-Cookie" => 'admin=1']],
    'colon in a name' => [['X-A: 1' => 'x']],
]);

it('keeps the safe items of a header list and drops only the unsafe one', function () {
    $response = stringResponseEncode(['Set-Cookie' => ['a=1', "b=2\r\nX-Injected: 1", 'c=3']]);

    expect($response)->toContain("Set-Cookie: a=1\r\nSet-Cookie: c=3\r\n")
        ->and(str_contains($response, 'X-Injected'))->toBeFalse();
});
