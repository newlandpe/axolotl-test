<?php

declare(strict_types=1);

namespace Newlandpe\PmmpTest\Cli;

/** One clean server, one PHPUnit run. */
final class TestRun{

	private string $directory;

	/** @param array<string, string|null> $options */
	public function __construct(private string $packageRoot, private Config $config, private array $options){
		$this->directory = sys_get_temp_dir() . "/pmmp-test-" . bin2hex(random_bytes(6));
	}

	public function execute() : int{
		$phar = $this->requireFile("phar", "--phar");
		$phpunit = $this->requireFile("phpunit", "--phpunit or PMMP_TEST_PHPUNIT");
		$server = ServerCore::resolve($this->options["server"] ?? $this->config->server ?? throw new SetupException("No server is configured"));

		$services = [];
		try{
			Paths::makeDirectory("{$this->directory}/plugins");
			foreach($this->config->services as $name => $definition){
				$services[] = $service = new Service((string) $name, (array) $definition, $this->config->root, $this->directory);
				$service->start();
			}
			$this->prepare($phar, $phpunit);
			return $this->runServer($server);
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

	private function prepare(string $phar, string $phpunit) : void{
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

		$this->buildRunner("{$this->directory}/plugins/PmmpTestRunner.phar");

		$junit = $this->options["log-junit"];
		file_put_contents("{$this->directory}/run.json", json_encode([
			"plugin" => $description["name"],
			"phpunit" => $phpunit,
			"tests" => $this->config->tests,
			"filter" => $this->options["filter"],
			"junit" => $junit === null ? null : Paths::resolve((string) getcwd(), $junit),
			"started" => "{$this->directory}/started",
			"result" => "{$this->directory}/result.json"
		], JSON_THROW_ON_ERROR));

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

		$deadline = microtime(true) + $this->config->timeout;
		$timedOut = false;
		while(proc_get_status($process)["running"]){
			if(microtime(true) > $deadline){
				$timedOut = true;
				proc_terminate($process, 9);
			}
			usleep(100_000);
		}
		proc_close($process);

		if(!is_file("{$this->directory}/started")){
			throw new SetupException($timedOut ? "The server timed out before the tests started" : "The server stopped before the tests started");
		}
		if(!is_file("{$this->directory}/result.json")){
			fwrite(STDERR, $timedOut ? "The test run timed out\n" : "The server stopped without a test result\n");
			return 1;
		}
		$result = json_decode((string) file_get_contents("{$this->directory}/result.json"), true, flags: JSON_THROW_ON_ERROR);
		if(is_file($errorLog) && filesize($errorLog) > 0){
			fwrite(STDERR, "PHP diagnostics were reported:\n" . file_get_contents($errorLog));
			return 1;
		}
		return $result["exitCode"] === 0 ? 0 : 1;
	}
}
