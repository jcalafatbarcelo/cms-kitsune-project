<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

use Modules\Core\Language\Services\LanguagePackLock;

[$script, $lockPath, $corePath, $basePath, $goPath, $signalPath] = $argv;
$deadline = microtime(true) + 5;

while (! file_exists($goPath)) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "Timed out waiting for catalog write signal.\n");
        exit(2);
    }

    usleep(10_000);
}

$probe = @fopen($lockPath, 'c');
$blocked = $probe !== false && @flock($probe, LOCK_SH | LOCK_NB) === false;

if ($probe !== false) {
    if (! $blocked) {
        @flock($probe, LOCK_UN);
    }

    @fclose($probe);
}

file_put_contents($signalPath, $blocked ? 'blocked' : 'acquired');
$lock = new LanguagePackLock($lockPath);
$snapshot = $lock->shared(fn (): array => [
    'core' => (string) file_get_contents($corePath),
    'base' => (string) file_get_contents($basePath),
]);

echo json_encode($snapshot, JSON_THROW_ON_ERROR);
