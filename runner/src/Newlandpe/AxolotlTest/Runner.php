<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest;

use Newlandpe\AxolotlTest\Player\PacketLog;
use Newlandpe\AxolotlTest\Player\TestPlayer;
use Newlandpe\AxolotlTest\Session\DefaultSessionAdapter;
use pocketmine\event\EventPriority;
use pocketmine\event\player\PlayerCreationEvent;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskHandler;
use PHPUnit\TextUI\Command;

/** Runs PHPUnit in a Fiber that is resumed once per tick. */
final class Runner extends PluginBase{

	private ?\Fiber $fiber = null;
	private ?TaskHandler $task = null;

	protected function onEnable() : void{
		$adapter = new DefaultSessionAdapter($this->getServer());
		Environment::$sessions = $adapter;
		Environment::$errors = new ErrorLog();
		$this->getServer()->getLogger()->addAttachment(Environment::$errors);
		Environment::$packets = $packets = new PacketLog();
		$this->getServer()->getPluginManager()->registerEvent(
			DataPacketSendEvent::class,
			function(DataPacketSendEvent $event) use ($adapter, $packets) : void{
				foreach($event->getTargets() as $session){
					if($adapter->owns($session)){
						foreach($event->getPackets() as $packet){
							$packets->add($session, $packet);
						}
					}
				}
			},
			EventPriority::MONITOR,
			$this
		);
		$this->getServer()->getPluginManager()->registerEvent(
			PlayerCreationEvent::class,
			function(PlayerCreationEvent $event) use ($adapter) : void{
				if($adapter->owns($event->getNetworkSession())){
					$event->setPlayerClass(TestPlayer::class);
				}
			},
			EventPriority::MONITOR,
			$this
		);
		$this->task = $this->getScheduler()->scheduleRepeatingTask(new ClosureTask($this->tick(...)), 1);
	}

	private function tick() : void{
		if($this->fiber === null){
			$this->fiber = new \Fiber($this->runTests(...));
			$this->fiber->start();
		}elseif($this->fiber->isSuspended()){
			$this->fiber->resume();
		}
		if($this->fiber->isTerminated()){
			$this->task?->cancel();
			$this->getServer()->shutdown();
		}
	}

	private function runTests() : void{
		$exitCode = 1;
		$run = null;
		try{
			$run = json_decode((string) file_get_contents((string) getenv("PMMP_TEST_RUN")), true, flags: JSON_THROW_ON_ERROR);
			file_put_contents($run["started"], "");
			Environment::$progressFile = $run["progress"];
			Environment::$plugin = $this->getServer()->getPluginManager()->getPlugin($run["plugin"]);
			if(Environment::$plugin === null || !Environment::$plugin->isEnabled()){
				throw new \RuntimeException("Plugin {$run["plugin"]} is not enabled");
			}
			require_once $run["phpunit"];
			$startup = Environment::$errors?->drain() ?? [];
			if($startup !== []){
				fwrite(STDERR, "Errors were logged while the server started:\n" . implode("\n", $startup) . "\n");
			}

			$arguments = ["phpunit", "--no-configuration", "--do-not-cache-result", "--colors=never"];
			if($run["filter"] !== null){
				array_push($arguments, "--filter", $run["filter"]);
			}
			if($run["junit"] !== null){
				array_push($arguments, "--log-junit", $run["junit"]);
			}
			$arguments[] = $run["tests"];
			$exitCode = (new Command())->run($arguments, false);
			if($startup !== []){
				$exitCode = 1;
			}
			$unclaimed = Environment::$errors?->drain() ?? [];
			if($unclaimed !== []){
				fwrite(STDERR, "Errors were logged outside of a test:\n" . implode("\n", $unclaimed) . "\n");
				$exitCode = 1;
			}
		}catch(\Throwable $e){
			$this->getLogger()->logException($e);
		}
		if($run !== null){
			file_put_contents($run["result"], json_encode(["exitCode" => $exitCode]));
		}
	}
}
