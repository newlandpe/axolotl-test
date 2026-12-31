<?php

declare(strict_types=1);

use Newlandpe\PmmpTest\ServerTestCase;
use pocketmine\network\mcpe\protocol\SetTitlePacket;

final class AdapterTest extends ServerTestCase{

	public function testPlayerJoins() : void{
		$player = $this->join("Joiner");

		self::assertTrue($player->isOnline());
		self::assertTrue($player->hasSpawned());
	}

	public function testMessageIsRecorded() : void{
		$player = $this->join();
		$player->command("hello");

		$player->expectMessage("Hello, " . $player->getName());
	}

	public function testMoreCommandsThanOneTickAccepts() : void{
		$player = $this->join();
		for($i = 0; $i < 5; ++$i){
			self::assertTrue($player->command("hello"));
			$player->expectMessage("Hello, " . $player->getName());
		}
	}

	public function testFormCanBeAnswered() : void{
		$player = $this->join();
		$player->command("menu");
		$player->expectForm("Menu")->click("Greet");

		$player->expectMessage("Greetings from the menu");
	}

	public function testSentPacketsAreRecorded() : void{
		$player = $this->join();
		$player->command("effects");

		$title = $player->expectPacket(SetTitlePacket::class, fn(SetTitlePacket $packet) => $packet->type === SetTitlePacket::TYPE_SET_TITLE);
		self::assertSame("Big title", $title->text);
	}

	public function testPlayerCanQuitAndReturn() : void{
		$player = $this->join("Returner");
		$player->quit();
		self::assertNull($player->getServer()->getPlayerExact("Returner"));
		$this->waitTicks(2);

		self::assertTrue($this->join("Returner")->hasSpawned());
	}
}
