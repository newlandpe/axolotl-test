<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Session;

use Newlandpe\AxolotlTest\Player\TestPlayer;
use pocketmine\network\mcpe\NetworkSession;

/**
 * The only boundary that depends on server core internals.
 */
interface SessionAdapter{

	/** Opens a session and logs it in under the given name. */
	public function connect(string $name, string $ip, string $locale) : NetworkSession;

	/** Moves the spawn sequence forward; returns the player once it has spawned. */
	public function advance(NetworkSession $session) : ?TestPlayer;

	public function disconnect(NetworkSession $session) : void;

	public function owns(NetworkSession $session) : bool;
}
