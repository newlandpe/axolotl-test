<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Cli;

final class Config{

	/**
	 * @param list<string>                       $plugins
	 * @param list<string>                       $phases
	 * @param array<string, array<string, mixed>> $services
	 */
	private function __construct(
		public readonly string $root,
		public readonly ?string $server,
		public readonly string $tests,
		public readonly int $timeout,
		public readonly int $testTimeout,
		public readonly array $plugins,
		public readonly array $phases,
		public readonly bool $isolateFiles,
		public readonly array $services
	){}

	public static function load(string $file) : self{
		if(!is_file($file)){
			throw new SetupException("Configuration file $file does not exist");
		}
		$data = yaml_parse_file($file);
		if(!is_array($data)){
			throw new SetupException("Configuration file $file is not a YAML map");
		}
		$root = dirname((string) realpath($file));
		$phases = array_values(array_map(fn(mixed $phase) => Paths::resolve($root, (string) $phase), (array) ($data["phases"] ?? [])));

		$isolation = (string) ($data["isolation"] ?? "run");
		if($isolation !== "run" && $isolation !== "file"){
			throw new SetupException("isolation must be \"run\" or \"file\"");
		}
		if($isolation === "file" && $phases !== []){
			throw new SetupException("phases share their data, so they cannot be used with isolation: file");
		}

		return new self(
			$root,
			isset($data["server"]) ? (string) $data["server"] : null,
			Paths::resolve($root, (string) ($data["tests"] ?? "tests")),
			(int) ($data["timeout"] ?? 120),
			(int) ($data["test_timeout"] ?? 60),
			array_values(array_map(fn(mixed $plugin) => Paths::resolve($root, (string) $plugin), (array) ($data["plugins"] ?? []))),
			$phases,
			$isolation === "file",
			(array) ($data["services"] ?? [])
		);
	}
}
