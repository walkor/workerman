<?php

use Workerman\Protocols\Frame;

it('tests ::input', function () {
    expect(Frame::input('foo'))->toBe(0)
        ->and(Frame::input("\0\0\0*foobar"))
        ->toBe(42);
});

it('tests ::decode', function () {
    $buffer = pack('N', 5) . 'jhdxr';
    expect(Frame::decode($buffer))
        ->toBe('jhdxr');
});

it('tests ::encode', function () {
    expect(Frame::encode('jhdxr'))
        ->toBe(pack('N', 9) . 'jhdxr');
});

it('reports a length smaller than the 4-byte header as invalid instead of waiting forever', function (int $length) {
    expect(Frame::input(pack('N', $length) . 'payload'))->toBe(-1);
})->with([[0], [1], [3]]);

it('accepts an empty frame', function () {
    expect(Frame::input(pack('N', 4)))->toBe(4);
});
