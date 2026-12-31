<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Player;

use pocketmine\network\mcpe\protocol\LevelSoundEventPacket;
use pocketmine\network\mcpe\protocol\PlaySoundPacket;
use pocketmine\network\mcpe\protocol\SetTitlePacket;
use pocketmine\network\mcpe\protocol\TextPacket;
use pocketmine\network\mcpe\protocol\ToastRequestPacket;
use pocketmine\utils\TextFormat;

/** What the client would show on screen or play, read from the recorded packets. */
trait ScreenExpectations{

	public function expectTitle(string $part, int $timeout = 100) : void{
		$this->expectTitlePacket(SetTitlePacket::TYPE_SET_TITLE, "title", $part, $timeout);
	}

	public function expectSubtitle(string $part, int $timeout = 100) : void{
		$this->expectTitlePacket(SetTitlePacket::TYPE_SET_SUBTITLE, "subtitle", $part, $timeout);
	}

	public function expectActionBar(string $part, int $timeout = 100) : void{
		$this->expectTitlePacket(SetTitlePacket::TYPE_SET_ACTIONBAR_MESSAGE, "action bar", $part, $timeout);
	}

	public function expectPopup(string $part, int $timeout = 100) : void{
		$this->expectTextPacket(TextPacket::TYPE_POPUP, "popup", $part, $timeout);
	}

	public function expectTip(string $part, int $timeout = 100) : void{
		$this->expectTextPacket(TextPacket::TYPE_TIP, "tip", $part, $timeout);
	}

	/** Matches the title or the body. */
	public function expectToast(string $part, int $timeout = 100) : void{
		$this->expectPacket(
			ToastRequestPacket::class,
			fn(ToastRequestPacket $packet) => str_contains(TextFormat::clean($packet->getTitle() . "\n" . $packet->getBody()), $part),
			$timeout,
			"toast \"$part\""
		);
	}

	/** A sound sent by name. Other vanilla sounds can be matched with expectPacket(). */
	public function expectSound(string $name, int $timeout = 100) : void{
		$this->await(function() use ($name) : bool{
			foreach($this->packets() as $packet){
				if(($packet instanceof PlaySoundPacket && $packet->soundName === $name) || ($packet instanceof LevelSoundEventPacket && $packet->sound === $name)){
					return true;
				}
			}
			return false;
		}, $timeout, "sound \"$name\"");
	}

	private function expectTitlePacket(int $type, string $kind, string $part, int $timeout) : void{
		$this->expectPacket(
			SetTitlePacket::class,
			fn(SetTitlePacket $packet) => $packet->type === $type && str_contains(TextFormat::clean($packet->text), $part),
			$timeout,
			"$kind \"$part\"",
			$kind
		);
	}

	private function expectTextPacket(int $type, string $kind, string $part, int $timeout) : void{
		$this->expectPacket(
			TextPacket::class,
			fn(TextPacket $packet) => $packet->type === $type && str_contains(TextFormat::clean($packet->message), $part),
			$timeout,
			"$kind \"$part\"",
			$kind
		);
	}
}
