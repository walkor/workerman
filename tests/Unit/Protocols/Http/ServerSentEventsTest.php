<?php

use Workerman\Protocols\Http\ServerSentEvents;

it('tests ' . ServerSentEvents::class, function () {
    $data = [
        'event' => 'ping',
        'data' => 'some thing',
        'id' => 1000,
        'retry' => 5000,
    ];
    $sse = new ServerSentEvents($data);
    $expected = "event: {$data['event']}\nid: {$data['id']}\nretry: {$data['retry']}\ndata: {$data['data']}\n\n";
    expect((string)$sse)->toBe($expected);
});

it('keeps every line of the data field inside the same event, whatever the line ending', function (string $data, string $expected) {
    expect((string)new ServerSentEvents(['event' => 'chat', 'data' => $data]))->toBe("event: chat\n$expected\n");
})->with([
    'LF' => ["a\nb", "data: a\ndata: b\n"],
    'CRLF' => ["a\r\nb", "data: a\ndata: b\n"],
    'CR' => ["a\rb", "data: a\ndata: b\n"],
    'CR that tries to start a new event' => ["a\r\revent: admin\rdata: forged", "data: a\ndata: \ndata: event: admin\ndata: data: forged\n"],
    'mixed endings' => ["a\r\n\nb\rc", "data: a\ndata: \ndata: b\ndata: c\n"],
    'no line break' => ['plain', "data: plain\n"],
]);

it('removes line breaks from the single-line fields', function () {
    $event = new ServerSentEvents([
        '' => "note\revent: admin",
        'event' => "chat\n\ndata: forged",
        'id' => "7\r\ndata: forged",
        'retry' => "1000\rdata: forged",
        'data' => 'ok',
    ]);

    expect((string)$event)->toBe(": noteevent: admin\nevent: chatdata: forged\nid: 7data: forged\nretry: 1000data: forged\ndata: ok\n\n");
});
