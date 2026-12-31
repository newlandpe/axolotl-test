<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Cli;

/** A background process the tests depend on. */
final class Service{

	/** @var resource|null */
	private $process = null;

	/** @param array<string, mixed> $definition */
	public function __construct(
		private string $name,
		private array $definition,
		private string $root,
		private string $runDirectory
	){}

	public function start() : void{
		$command = array_map($this->expand(...), array_values((array) ($this->definition["command"] ?? [])));
		if($command === [] || $command[0] === ""){
			throw new SetupException("Service {$this->name} has no command");
		}
		$workdir = Paths::resolve($this->root, $this->expand((string) ($this->definition["workdir"] ?? $this->runDirectory)));
		Paths::makeDirectory($workdir);
		foreach((array) ($this->definition["copy"] ?? []) as $from => $to){
			Paths::copy(Paths::resolve($this->root, $this->expand((string) $from)), Paths::resolve($workdir, $this->expand((string) $to)));
		}

		$environment = getenv();
		foreach((array) ($this->definition["env"] ?? []) as $key => $value){
			$environment[$key] = $this->expand((string) $value);
		}

		$log = "{$this->runDirectory}/{$this->name}.log";
		$process = @proc_open($command, [["file", "/dev/null", "r"], ["file", $log, "a"], ["file", $log, "a"]], $pipes, $workdir, $environment);
		if($process === false){
			throw new SetupException("Service {$this->name} could not be started");
		}
		$this->process = $process;
		$this->awaitReady($log);
	}

	public function stop() : void{
		if($this->process === null){
			return;
		}
		proc_terminate($this->process);
		for($i = 0; $i < 50 && proc_get_status($this->process)["running"]; ++$i){
			usleep(100_000);
		}
		if(proc_get_status($this->process)["running"]){
			proc_terminate($this->process, 9);
		}
		proc_close($this->process);
		$this->process = null;
	}

	private function awaitReady(string $log) : void{
		$marker = (string) ($this->definition["ready_log"] ?? "");
		$deadline = microtime(true) + (int) ($this->definition["ready_timeout"] ?? 60);
		while($marker !== "" && !str_contains((string) file_get_contents($log), $marker)){
			if(!proc_get_status($this->process)["running"] || microtime(true) > $deadline){
				throw new SetupException("Service {$this->name} did not become ready:\n" . file_get_contents($log));
			}
			usleep(100_000);
		}
	}

	/** Replaces ${RUN_DIR} and environment variables. */
	private function expand(string $value) : string{
		return (string) preg_replace_callback('/\$\{(\w+)\}/', function(array $match) : string{
			if($match[1] === "RUN_DIR"){
				return $this->runDirectory;
			}
			$variable = getenv($match[1]);
			if($variable === false){
				throw new SetupException("Environment variable {$match[1]} is not set (service {$this->name})");
			}
			return $variable;
		}, $value);
	}
}
