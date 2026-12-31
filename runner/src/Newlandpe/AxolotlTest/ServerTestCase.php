<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest;

use Newlandpe\AxolotlTest\Player\TestPlayer;
use Newlandpe\AxolotlTest\Session\SessionAdapter;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\DisconnectPacket;
use pocketmine\plugin\Plugin;
use pocketmine\utils\TextFormat;
use PHPUnit\Framework\TestCase;

/**
 * Base class for tests that run inside the server. Waiting suspends the current
 * Fiber, so it is only allowed from test code, never from listeners or tasks.
 */
abstract class ServerTestCase extends TestCase{

	private const JOIN_TIMEOUT = 600;

	/** @var list<NetworkSession> */
	private array $sessions = [];
	/** @var list<string> */
	private array $expectedErrors = [];

	public function join(?string $name = null, string $ip = "127.0.0.1", string $locale = "en_US") : TestPlayer{
		$adapter = $this->adapter();
		$name ??= "T" . bin2hex(random_bytes(6));
		$session = $this->connect($name, $ip, $locale);

		$player = null;
		$this->waitUntil(function() use ($adapter, $session, &$player) : bool{
			if(!$session->isConnected()){
				$this->fail("Joining was refused: " . $this->refusal($session));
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

	/** Expects the server or a plugin to turn the player away; returns the reason shown to them. */
	public function expectJoinRefused(?string $name = null, string $ip = "127.0.0.1", string $locale = "en_US") : string{
		$adapter = $this->adapter();
		$session = $this->connect($name ?? "T" . bin2hex(random_bytes(6)), $ip, $locale);
		$this->waitUntil(function() use ($adapter, $session) : bool{
			if($session->isConnected() && $adapter->advance($session) !== null){
				$this->fail("The player was able to join");
			}
			return !$session->isConnected();
		}, self::JOIN_TIMEOUT, "the join to be refused");

		return $this->refusal($session);
	}

	private function writeProgress(string $test) : void{
		if(Environment::$progressFile !== null){
			file_put_contents(Environment::$progressFile, $test);
		}
	}

	private function adapter() : SessionAdapter{
		return Environment::$sessions ?? throw new \LogicException("Tests must be run by pmmp-test");
	}

	private function connect(string $name, string $ip, string $locale) : NetworkSession{
		$session = $this->adapter()->connect($name, $ip, $locale);
		$this->sessions[] = $session;
		return $session;
	}

	private function refusal(NetworkSession $session) : string{
		foreach(Environment::$packets?->of($session) ?? [] as $packet){
			if($packet instanceof DisconnectPacket){
				return TextFormat::clean((string) $packet->message);
			}
		}
		return "";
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

	/** An error containing this text must be logged, and does not fail the test. */
	public function expectLoggedError(string $part) : void{
		$this->expectedErrors[] = $part;
	}

	/** @before */
	protected function reportRunningTest() : void{
		$this->writeProgress(static::class . "::" . $this->getName());
	}

	/** @postCondition */
	protected function assertOnlyExpectedErrorsWereLogged() : void{
		$errors = Environment::$errors?->drain() ?? [];
		foreach($this->expectedErrors as $part){
			$matching = array_filter($errors, fn(string $error) => str_contains($error, $part));
			self::assertNotEmpty($matching, "No error containing \"$part\" was logged");
			$errors = array_diff_key($errors, $matching);
		}
		$this->expectedErrors = [];
		if($errors !== []){
			$this->fail("Errors were logged:\n" . implode("\n", $errors));
		}
	}

	/** @after */
	protected function disconnectTestPlayers() : void{
		foreach($this->sessions as $session){
			Environment::$sessions?->disconnect($session);
		}
		$this->sessions = [];
		$this->waitTicks(1);
		$this->writeProgress("");
		//errors from quit handlers; those of a test that already failed are dropped with it
		$errors = Environment::$errors?->drain() ?? [];
		if($errors !== [] && !$this->hasFailed()){
			$this->fail("Errors were logged while the players left:\n" . implode("\n", $errors));
		}
	}
}
