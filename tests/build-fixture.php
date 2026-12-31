<?php

declare(strict_types=1);

$target = $argv[1] ?? __DIR__ . "/../build/Fixture.phar";
@mkdir(dirname($target), 0777, true);
@unlink($target);
(new Phar($target))->buildFromDirectory(__DIR__ . "/fixtures/plugin");

$companion = dirname($target) . "/Companion.phar";
@unlink($companion);
(new Phar($companion))->buildFromDirectory(__DIR__ . "/fixtures/companion");

$noisy = dirname($target) . "/Noisy.phar";
@unlink($noisy);
(new Phar($noisy))->buildFromDirectory(__DIR__ . "/fixtures/noisy");
