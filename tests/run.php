<?php

declare(strict_types=1);

// A small runner, so the tests need nothing but PHP: php tests/run.php
error_reporting(E_ALL);
set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if ((error_reporting() & $level) === 0) {
        return false;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});
ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');

require __DIR__ . '/../autoload.php';
require __DIR__ . '/support.php';
foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    require $file;
}

$failed = 0;
foreach (Tests::$all as $name => $body) {
    try {
        $body();
        echo "ok    {$name}\n";
    } catch (Throwable $exception) {
        $failed++;
        echo "FAIL  {$name}\n      {$exception->getMessage()} ({$exception->getFile()}:{$exception->getLine()})\n";
    }
}

printf("\n%d tests, %d failed\n", count(Tests::$all), $failed);
exit($failed === 0 ? 0 : 1);
