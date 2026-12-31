<?php

declare(strict_types=1);

namespace Newlandpe\PmmpTest;

use Newlandpe\PmmpTest\Player\TestPlayer;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\plugin\Plugin;
use PHPUnit\Framework\TestCase;

/**
 * Base class for tests that run inside the server. Waiting suspends the current
 * Fiber, so it is only allowed from test code, never from listeners or tasks.
 */
abstract class ServerTestCase extends TestCase{

	private const JOIN_TIMEOUT = 600;

	/** @var list<NetworkSession> */
	private array $sessions = [];

	public function join(?string $name = null, string $ip = "127.0.0.1", string $locale = "en_US") : TestPlayer{
		$adapter = Environment::$sessions ?? throw new \LogicException("Tests must be run by pmmp-test");
		$name ??= "T" . bin2hex(random_bytes(6));
		$session = $adapter->connect($name, $ip, $locale);
		$this->sessions[] = $session;

		$player = null;
		$this->waitUntil(function() use ($adapter, $session, &$player) : bool{
			if(!$session->isConnected()){
				$this->fail("The session was disconnected while joining");
			}
			$current = $session->getPlayer();
			if($current instanceof TestPlayer){
				$current->bind($this);
			}
			$player = $adapter->advance($session);
			return $player !== null;
		}, self::JOIN_TIMEOUT, "player $name to spawn");

		return $player;
	}

	public function waitTicks(int $ticks) : void{
		if(\Fiber::getCurrent() === null){
			throw new \LogicException("Waiting is only possible from test code");
		}
		for($i = 0; $i < $ticks; ++$i){
			\Fiber::suspend();
		}
	}

	public function waitUntil(callable $condition, int $timeout, string $what) : void{
		for($tick = 0; !$condition(); ++$tick){
			if($tick >= $timeout){
				$this->fail("Timed out after $timeout ticks waiting for $what");
			}
			$this->waitTicks(1);
		}
		$this->addToAssertionCount(1);
	}

	public function plugin() : Plugin{
		return Environment::$plugin ?? throw new \LogicException("The plugin under test is not loaded");
	}

	/** @after */
	protected function disconnectTestPlayers() : void{
		foreach($this->sessions as $session){
			Environment::$sessions?->disconnect($session);
		}
		$this->sessions = [];
		$this->waitTicks(1);
	}
}
