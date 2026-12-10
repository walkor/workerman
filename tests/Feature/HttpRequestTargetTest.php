<?php

use Symfony\Component\Process\PhpProcess;

$process = null;
beforeAll(function () use (&$process) {
    $process = new PhpProcess(file_get_contents(__DIR__ . '/Stub/HttpServer.php'));
    $process->start();
    usleep(250000);
});

afterAll(function () use (&$process) {
    $process->stop();
});

/**
 * Send raw bytes to the stub server: an http client would normalize the request-target before sending it.
 */
function httpRequestTargetRawRequest(string $raw): string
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

it('routes on the request-target as sent, not on a reinterpreted one', function (string $target, string $status) {
    expect(httpRequestTargetRawRequest("GET $target HTTP/1.1\r\nHost: a\r\n\r\n"))->toStartWith("HTTP/1.1 $status");
})->with([
    'plain path' => ['/get?a=1', '200'],
    'double slash is not a host' => ['//evil/get?a=1', '404'],
    'colon and digits are not a port' => ['/get:80', '404'],
])->skipOnWindows();

it('reports an uploaded file name without the directories the client sent', function () {
    $body = "--B\r\nContent-Disposition: form-data; name=\"file\"; filename=\"../../../x.php\"\r\nContent-Type: text/plain\r\n\r\nhi\r\n--B--\r\n";
    $response = httpRequestTargetRawRequest("POST /file HTTP/1.1\r\nHost: a\r\nContent-Type: multipart/form-data; boundary=B\r\nContent-Length: " . strlen($body) . "\r\n\r\n$body");
    $file = json_decode(substr($response, strpos($response, "\r\n\r\n") + 4), true);

    expect($file['name'])->toBe('x.php')
        ->and($file['full_path'])->toBe('../../../x.php')
        ->and($file['size'])->toBe(2);
})->skipOnWindows();
