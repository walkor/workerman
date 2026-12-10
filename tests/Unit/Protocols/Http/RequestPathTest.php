<?php

use Workerman\Protocols\Http\Request;

describe('Request::path() and ::queryString() keep the request-target as sent', function () {
    it('splits the request-target without reinterpreting it', function (string $target, string $path, string $query) {
        $request = new Request("GET $target HTTP/1.1\r\nHost: h\r\n\r\n");

        expect($request->path())->toBe($path)
            ->and($request->queryString())->toBe($query);
    })->with([
        'plain' => ['/a/b', '/a/b', ''],
        'root' => ['/', '/', ''],
        'query' => ['/a?x=1&y=2', '/a', 'x=1&y=2'],
        'empty query' => ['/a?', '/a', ''],
        'question mark inside the query' => ['/a?x=1?y', '/a', 'x=1?y'],
        'fragment is dropped' => ['/a?x=1#frag', '/a', 'x=1'],
        'fragment before a question mark' => ['/a#frag?x=1', '/a', ''],
        'leading double slash is not a host' => ['//evil/admin', '//evil/admin', ''],
        'leading double slash with query' => ['//evil/admin?x=1', '//evil/admin', 'x=1'],
        'colon and digits are not a port' => ['/a:80', '/a:80', ''],
        'colon after a double slash' => ['//a:b/x', '//a:b/x', ''],
        'colon in the query' => ['/a?t=10:30', '/a', 't=10:30'],
        'percent-encoding is left alone' => ['/a%2Fb%3Fc?d=%20', '/a%2Fb%3Fc', 'd=%20'],
    ]);

    it('parses the query string of a target that parse_url() rejected', function () {
        $request = new Request("GET /a:80?x=1 HTTP/1.1\r\nHost: h\r\n\r\n");

        expect($request->get('x'))->toBe('1');
    });
});
