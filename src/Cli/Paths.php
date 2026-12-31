<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Cli;

final class Paths{

	public static function resolve(string $base, string $path) : string{
		return str_starts_with($path, "/") ? $path : "$base/$path";
	}

	public static function makeDirectory(string $path) : void{
		if(!is_dir($path) && !mkdir($path, 0777, true) && !is_dir($path)){
			throw new SetupException("Cannot create directory $path");
		}
	}

	public static function copy(string $from, string $to) : void{
		if(is_dir($from)){
			self::makeDirectory($to);
			foreach(array_diff((array) scandir($from), [".", ".."]) as $entry){
				self::copy("$from/$entry", "$to/$entry");
			}
			return;
		}
		self::makeDirectory(dirname($to));
		if(!is_file($from) || !copy($from, $to)){
			throw new SetupException("Cannot copy $from to $to");
		}
	}

	public static function remove(string $path) : void{
		if(is_dir($path) && !is_link($path)){
			foreach(array_diff((array) scandir($path), [".", ".."]) as $entry){
				self::remove("$path/$entry");
			}
			rmdir($path);
		}elseif(file_exists($path) || is_link($path)){
			unlink($path);
		}
	}
}
