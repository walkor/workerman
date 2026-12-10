<?php

use Workerman\Protocols\Http\Session\FileSessionHandler;

it('creates session files and its own save directory for the owner only, even with umask 0', function () {
    $reflection = new ReflectionProperty(FileSessionHandler::class, 'sessionSavePath');
    $previousPath = $reflection->getValue();
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'workerman_perm_test_' . uniqid() . DIRECTORY_SEPARATOR;
    // Worker::daemonize() runs with umask(0).
    $umask = umask(0);

    try {
        $handler = new FileSessionHandler(['save_path' => $dir]);
        $sid = 'abcdefghijklmnopqrstuvwxyz012345';

        expect($handler->write($sid, 'a:1:{s:4:"user";s:5:"alice";}'))->toBeTrue();
        clearstatcache();
        $file = $dir . 'session_' . $sid;

        expect(fileperms($file) & 0777)->toBe(0600)
            ->and(fileperms($dir) & 0777)->toBe(0700)
            ->and($handler->read($sid))->toBe('a:1:{s:4:"user";s:5:"alice";}')
            // The handler must give the process umask back.
            ->and(umask())->toBe(0);

        // Rewriting an existing session keeps it private.
        expect($handler->write($sid, 'a:0:{}'))->toBeTrue();
        clearstatcache();
        expect(fileperms($file) & 0777)->toBe(0600);

        $handler->destroy($sid);
        expect(is_file($file))->toBeFalse();
    } finally {
        umask($umask);
        array_map('unlink', glob($dir . '*') ?: []);
        @rmdir($dir);
        $reflection->setValue(null, $previousPath);
    }
})->skipOnWindows();
