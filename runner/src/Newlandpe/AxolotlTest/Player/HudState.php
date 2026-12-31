<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Player;

use pocketmine\network\mcpe\protocol\BossEventPacket;
use pocketmine\network\mcpe\protocol\RemoveObjectivePacket;
use pocketmine\network\mcpe\protocol\SetDisplayObjectivePacket;
use pocketmine\network\mcpe\protocol\SetScorePacket;
use pocketmine\utils\TextFormat;

/** Boss bars and the sidebar, replayed from the recorded packets. */
trait HudState{

	/** @return list<array{title: string, health: float}> */
	public function bossBars() : array{
		$bars = [];
		foreach($this->packets(BossEventPacket::class) as $packet){
			$id = $packet->bossActorUniqueId;
			if($packet->eventType === BossEventPacket::TYPE_SHOW){
				$bars[$id] = ["title" => TextFormat::clean($packet->title), "health" => $packet->healthPercent];
			}elseif($packet->eventType === BossEventPacket::TYPE_HIDE){
				unset($bars[$id]);
			}elseif($packet->eventType === BossEventPacket::TYPE_TITLE && isset($bars[$id])){
				$bars[$id]["title"] = TextFormat::clean($packet->title);
			}elseif($packet->eventType === BossEventPacket::TYPE_HEALTH_PERCENT && isset($bars[$id])){
				$bars[$id]["health"] = $packet->healthPercent;
			}
		}
		return array_values($bars);
	}

	/**
	 * The sidebar as currently shown, lines ordered by ascending score.
	 *
	 * @return array{title: string, lines: list<string>}|null
	 */
	public function scoreboard() : ?array{
		$objective = null;
		$title = "";
		$entries = [];
		foreach($this->packets() as $packet){
			if($packet instanceof SetDisplayObjectivePacket && $packet->displaySlot === "sidebar"){
				$objective = $packet->objectiveName;
				$title = TextFormat::clean($packet->displayName);
			}elseif($packet instanceof RemoveObjectivePacket){
				unset($entries[$packet->objectiveName]);
				if($packet->objectiveName === $objective){
					$objective = null;
				}
			}elseif($packet instanceof SetScorePacket){
				//the two cores lay this packet out differently
				foreach(method_exists($packet, "getEntries") ? $packet->getEntries() : $packet->entries as $entry){
					$removed = property_exists($entry, "action") ? $entry->action->value === "remove" : $packet->type === SetScorePacket::TYPE_REMOVE;
					if($removed){
						foreach(array_keys($entries) as $name){
							unset($entries[$name][$entry->scoreboardId]);
						}
					}else{
						$entries[$entry->objectiveName][$entry->scoreboardId] = [$entry->score, TextFormat::clean($entry->customName ?? "#" . ($entry->actorUniqueId ?? "?"))];
					}
				}
			}
		}
		if($objective === null){
			return null;
		}
		$lines = array_values($entries[$objective] ?? []);
		usort($lines, fn(array $a, array $b) => $a[0] <=> $b[0]);
		return ["title" => $title, "lines" => array_column($lines, 1)];
	}

	public function expectBossBar(string $part, int $timeout = 100) : void{
		$this->await(
			fn() => array_filter($this->bossBars(), fn(array $bar) => str_contains($bar["title"], $part)) !== [],
			$timeout,
			"boss bar \"$part\""
		);
	}

	public function expectScoreboardLine(string $part, int $timeout = 100) : void{
		$this->await(
			fn() => array_filter($this->scoreboard()["lines"] ?? [], fn(string $line) => str_contains($line, $part)) !== [],
			$timeout,
			"scoreboard line \"$part\""
		);
	}
}
