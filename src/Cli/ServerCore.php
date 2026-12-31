<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Cli;

/** Resolves "owner/repo@version" or a local path to a server PHAR. */
final class ServerCore{

	public static function resolve(string $specification) : string{
		if(is_file($specification)){
			return (string) realpath($specification);
		}
		if(preg_match('~^([\w.-]+/[\w.-]+)@([\w.+-]+)$~', $specification, $match) !== 1){
			throw new SetupException("Server must be owner/repo@version or a PHAR path, got \"$specification\"");
		}
		[, $repository, $version] = $match;
		$cache = (getenv("XDG_CACHE_HOME") ?: getenv("HOME") . "/.cache") . "/pmmp-test/" . str_replace("/", "-", $repository);
		$file = "$cache/$version.phar";
		//"latest" moves, so it is downloaded every time
		if($version !== "latest" && is_file($file)){
			return $file;
		}
		Paths::makeDirectory($cache);
		$path = $version === "latest" ? "latest/download" : "download/$version";
		$url = "https://github.com/$repository/releases/$path/PocketMine-MP.phar";
		$process = proc_open(["curl", "-fsSL", "--retry", "3", "-o", "$file.part", $url], [1 => STDOUT, 2 => STDERR], $pipes);
		if($process === false || proc_close($process) !== 0 || !rename("$file.part", $file)){
			throw new SetupException("Cannot download $url");
		}
		return $file;
	}
}
