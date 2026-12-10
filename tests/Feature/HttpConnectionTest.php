<?php

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Psr7\Utils;
use Symfony\Component\Process\PhpProcess;

$process = null;
beforeAll(function () use (&$process) {
    $process = new PhpProcess(file_get_contents(__DIR__ . '/Stub/HttpServer.php'));
    $process->start();
    usleep(250000);
});

afterAll(function () use (&$process) {
    echo $process->getOutput();
    $process->stop();
});

it('tests http connection', function () {
    $client = new Client([
        'base_uri' => 'http://127.0.0.1:8080',
        'cookies' => true,
        'http_errors' => false,
    ]);

    $response = $client->get('/');
    expect($response->getStatusCode())
        ->toBe(200)
        ->and($response->getHeaderLine('Content-Length'))
        ->tobe('12')
        ->and($response->getBody()->getContents())
        ->toBe('Hello Chance');

    $data = [
        'foo' => 'bar',
        'key' => ['hello', 'chance']
    ];
    $response = $client->get('/get', [
        'query' => $data
    ]);
    expect($response->getBody()->getContents())
        ->toBeJson()
        ->json()
        ->toBe($data);

    $response = $client->post('/post', [
        'json' => $data
    ]);
    expect($response->getBody()->getContents())
        ->toBeJson()
        ->json()
        ->toBe($data);

    $response = $client->post('/header', [
        'headers' => [
            'foo' => 'bar'
        ]
    ]);
    expect($response->getBody()->getContents())
        ->toBe('bar');

    $cookie = new CookieJar();
    $client->get('/setSession', [
        'cookies' => $cookie
    ]);
    $response = $client->get('/session', [
        'cookies' => $cookie
    ]);
    expect($response->getBody()->getContents())
        ->toBe('bar');
    $response = $client->get('/session', [
        'cookies' => $cookie
    ]);
    expect($response->getBody()->getContents())
        ->toBe('');

    $response = $client->get('/sse', [
        'stream' => true,
    ]);
    $stream = $response->getBody();
    $i = 0;
    while (!$stream->eof()) {
        if ($i >= 5) {
            expect($stream->read(1024))->toBeEmpty();
            break;
        }
        $i++;
        expect($stream->read(1024))->toBe("data: hello$i\n\n");
    }

    $file = Utils::tryFopen(__DIR__ . '/Stub/HttpServer.php', 'r');
    $response = $client->post('/file', [
        'multipart' => [
            [
                'name' => 'file',
                'contents' => $file
            ]
        ]
    ]);
    expect($response->getBody()->getContents())
        ->toBeJson()
        ->json()
        ->toMatchArray([
            'name' => 'HttpServer.php',
            'error' => 0,
        ]);

    $response = $client->get('/404');
    expect($response->getStatusCode())
        ->toBe(404)
        ->and($response->getBody()->getContents())
        ->toBe('404 not found');
});
/**
 * Send raw bytes to the stub server and return everything it answers until it closes or goes quiet.
 */
function httpFeatureRawRequest(string $raw): string
{
    $socket = stream_socket_client('tcp://127.0.0.1:8080', $errno, $errstr, 2);
    stream_set_timeout($socket, 1);
    fwrite($socket, $raw);
    $response = '';
    while (!feof($socket)) {
        $chunk = fread($socket, 8192);
        if ($chunk === false || $chunk === '') {
            break;
        }
        $response .= $chunk;
    }
    fclose($socket);

    return $response;
}

it('answers 400 to a bare CR, LF or NUL in the header block over a real connection', function (string $raw) {
    expect(httpFeatureRawRequest($raw))->toStartWith('HTTP/1.1 400 Bad Request');
})->with([
    'LF hides a Content-Length' => ["GET / HTTP/1.1\r\nHost: a\r\nX-A: 1\nContent-Length: 5\r\n\r\n"],
    'CR hides a Content-Length' => ["GET / HTTP/1.1\r\nHost: a\r\nX-A: 1\rContent-Length: 5\r\n\r\n"],
    'NUL in a value' => ["GET / HTTP/1.1\r\nHost: a\r\nX-A: 1\0b\r\n\r\n"],
    'LF after the request line' => ["GET / HTTP/1.1\n\r\nHost: a\r\n\r\n"],
    'LF after the Host value' => ["GET / HTTP/1.1\r\nHost: a.com\n\r\n\r\n"],
])->skipOnWindows();

it('answers 413 to a chunk larger than maxPackageSize before its data arrives', function () {
    $response = httpFeatureRawRequest("POST /post HTTP/1.1\r\nHost: a\r\nTransfer-Encoding: chunked\r\n\r\n7FFFFFFF\r\nabc");

    expect($response)->toStartWith('HTTP/1.1 413 Payload Too Large');
})->skipOnWindows();

it('still serves a normal chunked request over a real connection', function () {
    $response = httpFeatureRawRequest("POST /post HTTP/1.1\r\nHost: a\r\nContent-Type: application/x-www-form-urlencoded\r\nTransfer-Encoding: chunked\r\n\r\n4\r\nfoo=\r\n3;ext=1\r\nbar\r\n0\r\n\r\n");

    expect($response)->toStartWith('HTTP/1.1 200 OK')->toEndWith('{"foo":"bar"}');
})->skipOnWindows();
