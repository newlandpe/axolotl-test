<?php

declare(strict_types=1);

use Newlandpe\AxolotlTest\ServerTestCase;
use pocketmine\block\VanillaBlocks;
use pocketmine\event\EventPriority;
use pocketmine\event\player\PlayerJumpEvent;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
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

	public function testPlayerWalksUntilBlocked() : void{
		$player = $this->join();
		$player->fall();
		$start = $player->getPosition();

		self::assertTrue($player->walkTo($start->add(3, 0, 0)));
		self::assertEqualsWithDelta($start->x + 3, $player->getPosition()->x, 0.05);

		$wall = $player->getPosition()->floor()->add(2, 0, 0);
		$world = $player->getWorld();
		$world->setBlock($wall, VanillaBlocks::STONE());
		$world->setBlock($wall->up(), VanillaBlocks::STONE());
		try{
			self::assertFalse($player->walkTo($start->add(8, 0, 0)));
			self::assertLessThan($wall->x, $player->getPosition()->x);
		}finally{
			$world->setBlock($wall, VanillaBlocks::AIR());
			$world->setBlock($wall->up(), VanillaBlocks::AIR());
		}
	}

	public function testJumpingAndFalling() : void{
		$player = $this->join();
		$player->fall();
		$ground = $player->getPosition();

		$jumps = 0;
		$this->plugin()->getServer()->getPluginManager()->registerEvent(PlayerJumpEvent::class, function() use (&$jumps) : void{
			++$jumps;
		}, EventPriority::MONITOR, $this->plugin());
		$player->jumpInPlace();
		self::assertSame(1, $jumps);
		self::assertEqualsWithDelta($ground->y, $player->getPosition()->y, 0.05);

		$this->waitTicks(60); //a new player is immune to damage for three seconds
		$player->teleport($ground->add(0, 10, 0));
		$this->waitTicks(1);
		$player->fall();
		self::assertEqualsWithDelta($ground->y, $player->getPosition()->y, 0.05);
		self::assertLessThan($player->getMaxHealth(), $player->getHealth(), "fall damage");
	}

	public function testPlayerStepsOntoSlabs() : void{
		$player = $this->join();
		$start = $player->getPosition();
		$slab = $start->floor()->add(2, 0, 0);
		$player->getWorld()->setBlock($slab, VanillaBlocks::STONE_SLAB());
		try{
			self::assertTrue($player->walkTo(new Vector3($slab->x + 0.5, $start->y, $start->z)));
			self::assertEqualsWithDelta($start->y + 0.5, $player->getPosition()->y, 0.01);
		}finally{
			$player->getWorld()->setBlock($slab, VanillaBlocks::AIR());
		}
	}

	public function testAdditionalPluginsAreLoaded() : void{
		$companion = $this->plugin()->getServer()->getPluginManager()->getPlugin("Companion");

		self::assertTrue($companion?->isEnabled());
	}

	public function testAnExpectedErrorDoesNotFailTheTest() : void{
		$this->expectLoggedError("Fixture failure");

		$this->join()->command("broken");
	}

	public function testPlayerCanQuitAndReturn() : void{
		$player = $this->join("Returner");
		$player->quit();
		self::assertNull($player->getServer()->getPlayerExact("Returner"));
		$this->waitTicks(2);

		self::assertTrue($this->join("Returner")->hasSpawned());
	}
}
