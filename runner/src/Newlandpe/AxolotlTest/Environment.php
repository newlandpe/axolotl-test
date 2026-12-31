<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest;

use Newlandpe\AxolotlTest\Player\PacketLog;
use Newlandpe\AxolotlTest\Session\SessionAdapter;
use pocketmine\plugin\Plugin;

/** What the runner hands over to test cases, which PHPUnit instantiates on its own. */
final class Environment{

	public static ?SessionAdapter $sessions = null;
	public static ?Plugin $plugin = null;
	public static ?PacketLog $packets = null;
	public static ?ErrorLog $errors = null;
	/** Holds the name of the running test, for the CLI to watch. */
	public static ?string $progressFile = null;
}
