<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Cli;

final class Application{

	private const USAGE = "Usage: pmmp-test run --phar file [--server owner/repo@version] [--config pmmp-test.yml] [--filter name] [--log-junit file] [--phpunit file]\n";

	public function __construct(private string $packageRoot){}

	/** @param list<string> $arguments */
	public function run(array $arguments) : int{
		if(array_shift($arguments) !== "run"){
			fwrite(STDERR, self::USAGE);
			return 2;
		}
		$options = ["phar" => null, "server" => null, "config" => "pmmp-test.yml", "filter" => null, "log-junit" => null, "phpunit" => getenv("PMMP_TEST_PHPUNIT") ?: null];
		while($arguments !== []){
			$option = array_shift($arguments);
			$key = substr($option, 2);
			if(!str_starts_with($option, "--") || !array_key_exists($key, $options) || $arguments === []){
				fwrite(STDERR, "Invalid option $option\n" . self::USAGE);
				return 2;
			}
			$options[$key] = array_shift($arguments);
		}

		try{
			return (new TestRun($this->packageRoot, Config::load((string) $options["config"]), $options))->execute();
		}catch(SetupException $e){
			fwrite(STDERR, $e->getMessage() . "\n");
			return 2;
		}
	}
}
