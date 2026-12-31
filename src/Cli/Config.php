<?php

declare(strict_types=1);

namespace Newlandpe\PmmpTest\Cli;

final class Config{

	/**
	 * @param list<string>                       $plugins
	 * @param array<string, array<string, mixed>> $services
	 */
	private function __construct(
		public readonly string $root,
		public readonly ?string $server,
		public readonly string $tests,
		public readonly int $timeout,
		public readonly array $plugins,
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

		return new self(
			$root,
			isset($data["server"]) ? (string) $data["server"] : null,
			Paths::resolve($root, (string) ($data["tests"] ?? "tests")),
			(int) ($data["timeout"] ?? 120),
			array_values(array_map(fn(mixed $plugin) => Paths::resolve($root, (string) $plugin), (array) ($data["plugins"] ?? []))),
			(array) ($data["services"] ?? [])
		);
	}
}
