<?php

use Workerman\Worker;

it('creates the pid file writable by the owner only, even with umask 0 and a leftover file', function () {
    $pidFile = sys_get_temp_dir() . '/workerman.pid-test.' . getmypid() . '.pid';
    $masterPid = new ReflectionProperty(Worker::class, 'masterPid');
    $oldPidFile = Worker::$pidFile;
    $oldMasterPid = $masterPid->getValue();
    // What daemonize() does, plus a pid file left behind by a version that created it 0666.
    $oldUmask = umask(0);
    file_put_contents($pidFile, '1');
    try {
        Worker::$pidFile = $pidFile;
        (new ReflectionMethod(Worker::class, 'saveMasterPid'))->invoke(null);
        clearstatcache();
        expect(fileperms($pidFile) & 0777)->toBe(0644)
            ->and(file_get_contents($pidFile))->toBe((string)getmypid())
            ->and(umask())->toBe(0);
    } finally {
        umask($oldUmask);
        @unlink($pidFile);
        Worker::$pidFile = $oldPidFile;
        $masterPid->setValue(null, $oldMasterPid);
    }
})->skipOnWindows();
