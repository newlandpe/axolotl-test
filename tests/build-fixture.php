<?php

declare(strict_types=1);

$target = $argv[1] ?? __DIR__ . "/../build/Fixture.phar";
@mkdir(dirname($target), 0777, true);
@unlink($target);
(new Phar($target))->buildFromDirectory(__DIR__ . "/fixtures/plugin");
