<?php

declare(strict_types=1);

/*
 * Runs the CLI against scenarios and checks the outcome.
 * Usage: php tests/cli.php <server> <phpunit>
 */

[, $server, $phpunit] = $argv;
$failed = false;

/** @param list<string> $expected fragments the output must contain */
function scenario(string $config, int $exitCode, array $expected) : void{
	global $server, $phpunit, $failed;

	$command = [PHP_BINARY, __DIR__ . "/../bin/pmmp-test", "run", "--phar", __DIR__ . "/../build/Fixture.phar",
		"--config", __DIR__ . "/$config", "--server", $server, "--phpunit", $phpunit];
	$output = [];
	exec(implode(" ", array_map("escapeshellarg", $command)) . " 2>&1", $output, $actual);
	$text = implode("\n", $output);

	$missing = array_filter($expected, fn(string $part) => !str_contains($text, $part));
	if($actual === $exitCode && $missing === []){
		echo "ok   $config\n";
		return;
	}
	$failed = true;
	echo "FAIL $config: exit code $actual, expected $exitCode; missing: " . implode(", ", $missing) . "\n$text\n";
}

scenario("restart.yml", 0, ["OK (1 test"]);
scenario("isolation.yml", 0, ["OK (1 test"]);
scenario("errors.yml", 1, ["ErrorTest::testLoggedErrorFailsTheTest", "Errors were logged", "Fixture failure", "Tests: 1,"]);
scenario("startup.yml", 1, ["Errors were logged while the server started", "Noisy startup"]);
scenario("hang.yml", 1, ["Test HangTest::testNeverReturns took longer than 5 seconds"]);

exit($failed ? 1 : 0);
