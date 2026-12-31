<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Cli;

/**
 * Runs the tests on a clean server, or with file isolation on one clean server
 * and set of services per test file. With phases, the server is restarted
 * between them and keeps its data; services stay up.
 */
final class TestRun{

	private string $directory;

	/** @param array<string, string|null> $options */
	public function __construct(private string $packageRoot, private Config $config, private array $options){}

	public function execute() : int{
		$phar = $this->requireFile("phar", "--phar");
		$phpunit = $this->requireFile("phpunit", "--phpunit or PMMP_TEST_PHPUNIT");
		$server = ServerCore::resolve($this->options["server"] ?? $this->config->server ?? throw new SetupException("No server is configured"));

		$reports = new JUnitReport();
		$groups = $this->config->isolateFiles
			? array_map(fn(string $file) => [$file], $this->testFiles())
			: [$this->config->phases ?: [$this->config->tests]];
		$exitCode = 0;
		foreach($groups as $paths){
			$exitCode = max($exitCode, $this->runGroup($paths, $phar, $phpunit, $server, $reports));
		}
		if($this->options["log-junit"] !== null){
			$reports->write(Paths::resolve((string) getcwd(), $this->options["log-junit"]));
		}
		return $exitCode;
	}

	/** @return list<string> */
	private function testFiles() : array{
		$tests = $this->config->tests;
		if(is_file($tests)){
			return [$tests];
		}
		$files = [];
		if(is_dir($tests)){
			foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($tests, \FilesystemIterator::SKIP_DOTS)) as $file){
				if(str_ends_with((string) $file, "Test.php")){
					$files[] = (string) $file;
				}
			}
		}
		sort($files);
		return $files ?: throw new SetupException("No *Test.php files in $tests");
	}

	/**
	 * @param list<string> $paths one server start each, over the same data
	 */
	private function runGroup(array $paths, string $phar, string $phpunit, string $server, JUnitReport $reports) : int{
		$this->directory = sys_get_temp_dir() . "/pmmp-test-" . bin2hex(random_bytes(6));
		$services = [];
		try{
			Paths::makeDirectory("{$this->directory}/plugins");
			foreach($this->config->services as $name => $definition){
				$services[] = $service = new Service((string) $name, (array) $definition, $this->config->root, $this->directory);
				$service->start();
			}
			$plugin = $this->prepare($phar);
			foreach($paths as $tests){
				$junit = "{$this->directory}/junit.xml";
				$this->writeRunFile($plugin, $phpunit, $tests, $junit);
				$exitCode = $this->runServer($server);
				$reports->add($junit);
				if($exitCode !== 0){
					//later phases depend on what this one left behind
					return $exitCode;
				}
			}
			return 0;
		}finally{
			foreach(array_reverse($services) as $service){
				$service->stop();
			}
			Paths::remove($this->directory);
		}
	}

	private function requireFile(string $option, string $hint) : string{
		$path = $this->options[$option];
		if($path === null || !is_file($path)){
			throw new SetupException("A file is required: $hint");
		}
		return (string) realpath($path);
	}

	/** @return string the name of the plugin under test */
	private function prepare(string $phar) : string{
		$description = yaml_parse((string) @file_get_contents("phar://$phar/plugin.yml"));
		if(!is_array($description) || !isset($description["name"])){
			throw new SetupException("$phar has no readable plugin.yml");
		}
		Paths::copy($phar, "{$this->directory}/plugins/" . basename($phar));

		foreach($this->config->plugins as $plugin){
			$target = "{$this->directory}/plugins/" . basename($plugin);
			if(!is_file($plugin) || file_exists($target)){
				throw new SetupException("Plugin $plugin is missing or its file name is already taken");
			}
			Paths::copy($plugin, $target);
		}

		$this->buildRunner("{$this->directory}/plugins/AxolotlTestRunner.phar");

		file_put_contents("{$this->directory}/server.properties", implode("\n", [
			"language=eng",
			"server-port=" . random_int(20000, 60000),
			"server-portv6=" . random_int(20000, 60000),
			"enable-ipv6=off",
			"xbox-auth=off",
			"enable-query=off",
			"level-type=FLAT",
			"auto-save=off"
		]) . "\n");
		file_put_contents("{$this->directory}/pocketmine.yml", yaml_emit([
			"settings" => ["enable-dev-builds" => true],
			"auto-report" => ["enabled" => false],
			"auto-updater" => ["enabled" => false],
			"anonymous-statistics" => ["enabled" => false]
		]));

		return (string) $description["name"];
	}

	private function writeRunFile(string $plugin, string $phpunit, string $tests, string $junit) : void{
		foreach(["started", "progress", "result.json", "php-errors.log", "junit.xml"] as $leftover){
			@unlink("{$this->directory}/$leftover");
		}
		file_put_contents("{$this->directory}/run.json", json_encode([
			"plugin" => $plugin,
			"phpunit" => $phpunit,
			"tests" => $tests,
			"filter" => $this->options["filter"],
			"junit" => $junit,
			"started" => "{$this->directory}/started",
			"progress" => "{$this->directory}/progress",
			"result" => "{$this->directory}/result.json"
		], JSON_THROW_ON_ERROR));
	}

	/** Built in a child process because phar.readonly cannot be changed at runtime. */
	private function buildRunner(string $target) : void{
		$code = '(new Phar($argv[1]))->buildFromDirectory($argv[2]);';
		$process = proc_open([PHP_BINARY, "-d", "phar.readonly=0", "-r", $code, "--", $target, "{$this->packageRoot}/runner"], [1 => STDOUT, 2 => STDERR], $pipes);
		if($process === false || proc_close($process) !== 0){
			throw new SetupException("The runner plugin could not be built");
		}
	}

	private function runServer(string $server) : int{
		$errorLog = "{$this->directory}/php-errors.log";
		$environment = getenv();
		$environment["PMMP_TEST_RUN"] = "{$this->directory}/run.json";
		$process = proc_open(
			[
				PHP_BINARY, "-d", "phar.readonly=0", "-d", "log_errors=1", "-d", "error_log=$errorLog", $server,
				"--no-wizard", "--disable-ansi", "--data={$this->directory}", "--plugins={$this->directory}/plugins"
			],
			[["pipe", "r"], STDOUT, STDERR],
			$pipes,
			$this->directory,
			$environment
		);
		if($process === false){
			throw new SetupException("The server could not be started");
		}

		$failure = $this->watch($process);
		proc_close($process);

		if(!is_file("{$this->directory}/started")){
			throw new SetupException($failure !== null ? "The server timed out before the tests started" : "The server stopped before the tests started");
		}
		if($failure !== null || !is_file("{$this->directory}/result.json")){
			fwrite(STDERR, ($failure ?? "The server stopped without a test result") . "\n");
			return 1;
		}
		$result = json_decode((string) file_get_contents("{$this->directory}/result.json"), true, flags: JSON_THROW_ON_ERROR);
		if(is_file($errorLog) && filesize($errorLog) > 0){
			fwrite(STDERR, "PHP diagnostics were reported:\n" . file_get_contents($errorLog));
			return 1;
		}
		return $result["exitCode"] === 0 ? 0 : 1;
	}

	/**
	 * Waits for the server to exit, killing it when the run or a single test takes too long.
	 *
	 * @param resource $process
	 *
	 * @return string|null why the server was killed
	 */
	private function watch($process) : ?string{
		$deadline = microtime(true) + $this->config->timeout;
		$test = "";
		$testDeadline = INF;
		$failure = null;
		while(proc_get_status($process)["running"]){
			$current = (string) @file_get_contents("{$this->directory}/progress");
			if($current !== $test){
				$test = $current;
				$testDeadline = $test === "" ? INF : microtime(true) + $this->config->testTimeout;
			}
			if($failure === null){
				if(microtime(true) > $testDeadline){
					$failure = "Test $test took longer than {$this->config->testTimeout} seconds";
				}elseif(microtime(true) > $deadline){
					$failure = "The test run timed out" . ($test === "" ? "" : " while running $test");
				}
				if($failure !== null){
					proc_terminate($process, 9);
				}
			}
			usleep(100_000);
		}
		return $failure;
	}
}
