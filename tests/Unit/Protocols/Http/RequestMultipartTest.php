<?php

use Workerman\Protocols\Http\Request;

function createMultipartRequest(string $contentType, string $boundary): Request
{
    $body = "--$boundary\r\n"
        . "Content-Disposition: form-data; name=\"message\"\r\n"
        . "\r\n"
        . "hello\r\n"
        . "--$boundary\r\n"
        . "Content-Disposition: form-data; name=\"logFile\"; filename=\"test.log\"\r\n"
        . "Content-Type: application/octet-stream\r\n"
        . "\r\n"
        . "test log\r\n"
        . "--$boundary--\r\n";
    return new Request("POST /upload HTTP/1.1\r\n"
        . "Host: localhost\r\n"
        . "Content-Type: $contentType\r\n"
        . "Content-Length: " . strlen($body) . "\r\n"
        . "\r\n"
        . $body);
}

it('extracts multipart boundary from content-type', function (string $contentType, string $boundary) {
    $request = createMultipartRequest($contentType, $boundary);

    expect($request->post())->toBe(['message' => 'hello']);

    $file = $request->file('logFile');
    expect($file)->toMatchArray([
        'name' => 'test.log',
        'type' => 'application/octet-stream',
        'size' => 8,
        'error' => UPLOAD_ERR_OK,
    ])->and(file_get_contents($file['tmp_name']))->toBe('test log');
})->with([
    'plain' => ['multipart/form-data; boundary=ABC123', 'ABC123'],
    'followed by parameter' => ['multipart/form-data; boundary=ABC123; charset=UTF-8', 'ABC123'],
    'followed by parameter without space' => ['multipart/form-data; boundary=ABC123;charset=UTF-8', 'ABC123'],
    'followed by comma' => ['multipart/form-data; boundary=ABC123, charset=UTF-8', 'ABC123'],
    'followed by whitespace' => ['multipart/form-data; boundary=ABC123 ; charset=UTF-8', 'ABC123'],
    'preceded by parameter' => ['multipart/form-data; charset=UTF-8; boundary=ABC123', 'ABC123'],
    'quoted' => ['multipart/form-data; boundary="ABC123"', 'ABC123'],
    'quoted followed by parameter' => ['multipart/form-data; boundary="ABC123"; charset=UTF-8', 'ABC123'],
    'quoted with special chars' => ['multipart/form-data; boundary="AB C;1,2:3"; charset=UTF-8', 'AB C;1,2:3'],
    'case-insensitive parameter name' => ['multipart/form-data; Boundary=ABC123', 'ABC123'],
    'browser style' => [
        'multipart/form-data; boundary=----WebKitFormBoundary7MA4YWxkTrZu0gW',
        '----WebKitFormBoundary7MA4YWxkTrZu0gW',
    ],
]);

it('ignores malformed multipart boundary', function (string $contentType) {
    $request = createMultipartRequest($contentType, 'ABC123');

    expect($request->file())->toBe([]);
})->with([
    'empty' => ['multipart/form-data; boundary='],
    'empty quoted' => ['multipart/form-data; boundary=""'],
    'unterminated quote' => ['multipart/form-data; boundary="ABC123'],
]);

it('reads the fields and files of a part', function (string $disposition, array $post, array $files) {
    $body = "--ABC123\r\n"
        . "Content-Type: text/plain; charset=utf-8\r\n"
        . "Content-Disposition: $disposition\r\n"
        . "\r\n"
        . "hello\r\n"
        . "--ABC123--\r\n";
    $request = new Request("POST /upload HTTP/1.1\r\n"
        . "Host: localhost\r\n"
        . "Content-Type: multipart/form-data; boundary=ABC123\r\n"
        . "Content-Length: " . strlen($body) . "\r\n"
        . "\r\n"
        . $body);

    expect($request->post())->toBe($post)
        ->and(array_map(fn ($file) => $file['name'], $request->file()))->toBe($files);
})->with([
    'field' => ['form-data; name="title"', ['title' => 'hello'], []],
    'field without quotes' => ['form-data; name=title', ['title' => 'hello'], []],
    'field followed by parameter' => ['form-data; name="title"; charset=utf-8', ['title' => 'hello'], []],
    'field named like a file' => ['form-data; name="a; filename=b"', ['a;_filename=b' => 'hello'], []],
    'array field without quotes' => ['form-data; name=tags[]', ['tags' => ['hello']], []],
    'file' => ['form-data; name="file"; filename="a.txt"', [], ['file' => 'a.txt']],
    'file without quotes' => [
        "form-data; name=file; filename=a.txt; filename*=utf-8''a.txt",
        [],
        ['file' => 'a.txt'],
    ],
    'file with quoted name only' => [
        "form-data; name=file; filename=\"my report.txt\"; filename*=utf-8''my%20report.txt",
        [],
        ['file' => 'my report.txt'],
    ],
    'file without spaces' => ['form-data;name="file";filename="a.txt"', [], ['file' => 'a.txt']],
    'filename before name' => ['form-data; filename="a.txt"; name="file"', [], ['file' => 'a.txt']],
    'colon in filename' => ['form-data; name="file"; filename="Re: a.txt"', [], ['file' => 'Re: a.txt']],
    'semicolon in filename' => ['form-data; name="file"; filename="a; name=b.txt"', [], ['file' => 'a; name=b.txt']],
    'quote in filename' => ['form-data; name="file"; filename="a"b.txt"', [], ['file' => 'a"b.txt']],
    'empty filename' => ['form-data; name="file"; filename=""', [], ['file' => '']],
]);
