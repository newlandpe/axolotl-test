<?php

declare(strict_types=1);

use Newlandpe\PmmpTest\ServerTestCase;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\VanillaItems;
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

	public function testScreenEffectsAreRecorded() : void{
		$player = $this->join();
		$player->command("effects");

		$player->expectTitle("Big title");
		$player->expectSubtitle("Small title");
		$player->expectActionBar("Action bar text");
		$player->expectPopup("Popup text");
		$player->expectTip("Tip text");
		$player->expectToast("Toast body");
		$player->expectSound("random.fixture");
		self::assertNotEmpty($player->packets(SetTitlePacket::class));
	}

	public function testBossBarAndScoreboardAreTracked() : void{
		$player = $this->join();
		$player->command("hud");

		$player->expectBossBar("Boss title");
		$player->expectScoreboardLine("First line");
		self::assertSame("Board title", $player->scoreboard()["title"] ?? null);
		self::assertSame(0.5, $player->bossBars()[0]["health"]);
	}

	public function testKickReasonIsAvailable() : void{
		$player = $this->join();
		self::assertNull($player->disconnectReason());
		$player->command("leave");

		$player->expectDisconnect("Kicked by the fixture");
		self::assertFalse($player->isConnected());
		self::assertSame("Kicked by the fixture", $player->disconnectReason());
	}

	public function testAddressAndLocaleCanBeChosen() : void{
		$player = $this->join(ip: "198.51.100.7", locale: "uk_UA");

		self::assertSame("198.51.100.7", $player->getNetworkSession()->getIp());
		self::assertSame("uk_UA", $player->getLocale());
	}

	public function testPluginCanRefuseAJoin() : void{
		self::assertStringContainsString("Blocked address", $this->expectJoinRefused(ip: "203.0.113.66"));
	}

	public function testNameBanRefusesAJoin() : void{
		$bans = $this->plugin()->getServer()->getNameBans();
		$bans->addBan("Banned", "Fixture ban");
		try{
			self::assertStringContainsString("Fixture ban", $this->expectJoinRefused("Banned"));
		}finally{
			$bans->remove("Banned");
		}
	}

	public function testWindowSlotsCanBeClicked() : void{
		$player = $this->join();
		$chest = $player->getPosition()->floor()->add(1, 0, 0);
		$player->getWorld()->setBlock($chest, VanillaBlocks::CHEST());
		try{
			self::assertTrue($player->interactBlock($chest));
			$window = $player->window();
			self::assertNotNull($window);
			$window->setItem(0, VanillaItems::DIAMOND());
			$window->setItem(1, VanillaItems::DIAMOND()->setCustomName("Menu item"));

			self::assertFalse($player->clickSlot(1), "a listener cancels this click");
			self::assertTrue($player->clickSlot(0));
			self::assertTrue($window->getItem(0)->isNull());
			self::assertTrue($player->getCursorInventory()->getItem(0)->equals(VanillaItems::DIAMOND()));

			$player->closeWindow();
			self::assertNull($player->window());
		}finally{
			$player->getWorld()->setBlock($chest, VanillaBlocks::AIR());
		}
	}

	public function testPlayerCanQuitAndReturn() : void{
		$player = $this->join("Returner");
		$player->quit();
		self::assertNull($player->getServer()->getPlayerExact("Returner"));
		$this->waitTicks(2);

		self::assertTrue($this->join("Returner")->hasSpawned());
	}
}
