<?php

declare(strict_types=1);

namespace Fixture;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\form\Form;
use pocketmine\network\mcpe\protocol\PlaySoundPacket;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

final class Main extends PluginBase{

	public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
		if($sender instanceof Player && $command->getName() === "effects"){
			$sender->sendTitle("Big title", "Small title");
			$sender->sendActionBarMessage("Action bar text");
			$sender->sendPopup("Popup text");
			$sender->sendTip("Tip text");
			$sender->sendToastNotification("Toast title", "Toast body");
			$sender->getNetworkSession()->sendDataPacket(PlaySoundPacket::create("random.fixture", 0.0, 0.0, 0.0, 1.0, 1.0, null));
		}elseif($command->getName() === "hello"){
			$sender->sendMessage("Hello, " . $sender->getName());
		}elseif($sender instanceof Player){
			$sender->sendForm(new class implements Form{
				public function jsonSerialize() : mixed{
					return ["type" => "form", "title" => "Menu", "content" => "", "buttons" => [["text" => "Greet"]]];
				}

				public function handleResponse(Player $player, mixed $data) : void{
					if($data === 0){
						$player->sendMessage("Greetings from the menu");
					}
				}
			});
		}
		return true;
	}
}
