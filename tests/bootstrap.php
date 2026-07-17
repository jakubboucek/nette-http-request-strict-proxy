<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

Tester\Environment::setup();
Tester\Environment::setupFunctions();

function getTempDir(): string
{
    static $dir = null;

    if ($dir === null) {
        $dir = __DIR__ . '/tmp/' . getmypid();
        if (!is_dir($dir) && !mkdir($dir, 0o777, true) && !is_dir($dir)) {
            throw new RuntimeException(sprintf('Unable to create temp directory "%s".', $dir));
        }
        Tester\Helpers::purge($dir);
    }

    return $dir;
}
