<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest;

use pmmp\thread\ThreadSafeArray;
use pocketmine\thread\log\ThreadSafeLoggerAttachment;
use pocketmine\utils\TextFormat;

/** Collects what any thread logs as an error or worse. */
final class ErrorLog extends ThreadSafeLoggerAttachment{

	/** @var ThreadSafeArray<int, string> */
	private ThreadSafeArray $errors;

	public function __construct(){
		$this->errors = new ThreadSafeArray();
	}

	public function log(string $level, string $message) : void{
		if(in_array($level, [\LogLevel::EMERGENCY, \LogLevel::ALERT, \LogLevel::CRITICAL, \LogLevel::ERROR], true)){
			$this->errors[] = TextFormat::clean($message);
		}
	}

	/** @return list<string> the errors logged since the last call */
	public function drain() : array{
		$errors = [];
		while(($error = $this->errors->shift()) !== null){
			$errors[] = $error;
		}
		return $errors;
	}
}
