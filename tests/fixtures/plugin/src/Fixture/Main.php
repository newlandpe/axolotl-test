<?php

declare(strict_types=1);

namespace Fixture;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\event\EventPriority;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\player\PlayerPreLoginEvent;
use pocketmine\form\Form;
use pocketmine\network\mcpe\protocol\BossEventPacket;
use pocketmine\network\mcpe\protocol\PlaySoundPacket;
use pocketmine\network\mcpe\protocol\SetDisplayObjectivePacket;
use pocketmine\network\mcpe\protocol\SetScorePacket;
use pocketmine\network\mcpe\protocol\types\ScorePacketEntry;
use pocketmine\network\mcpe\protocol\types\ScorePacketEntryAction;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

final class Main extends PluginBase{

	protected function onEnable() : void{
		$this->getServer()->getPluginManager()->registerEvent(PlayerPreLoginEvent::class, function(PlayerPreLoginEvent $event) : void{
			if($event->getIp() === "203.0.113.66"){
				$event->setKickFlag(PlayerPreLoginEvent::KICK_FLAG_PLUGIN, "Blocked address");
			}
		}, EventPriority::NORMAL, $this);

		$this->getServer()->getPluginManager()->registerEvent(InventoryTransactionEvent::class, function(InventoryTransactionEvent $event) : void{
			foreach($event->getTransaction()->getActions() as $action){
				if($action->getSourceItem()->getCustomName() === "Menu item"){
					$event->cancel();
				}
			}
		}, EventPriority::NORMAL, $this);
	}

	public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
		if($sender instanceof Player && $command->getName() === "effects"){
			$sender->sendTitle("Big title", "Small title");
			$sender->sendActionBarMessage("Action bar text");
			$sender->sendPopup("Popup text");
			$sender->sendTip("Tip text");
			$sender->sendToastNotification("Toast title", "Toast body");
			$sound = new PlaySoundPacket();
			$sound->soundName = "random.fixture";
			$sound->x = $sound->y = $sound->z = 0.0;
			$sound->volume = $sound->pitch = 1.0;
			$sender->getNetworkSession()->sendDataPacket($sound);
		}elseif($sender instanceof Player && $command->getName() === "hud"){
			$session = $sender->getNetworkSession();
			$session->sendDataPacket(BossEventPacket::show(1, "Boss title", 0.5));
			$session->sendDataPacket(SetDisplayObjectivePacket::create("sidebar", "board", "Board title", "dummy", 0));
			$entry = new ScorePacketEntry();
			$entry->scoreboardId = 1;
			$entry->objectiveName = "board";
			$entry->score = 1;
			$entry->customName = "First line";
			if(class_exists(ScorePacketEntryAction::class)){
				$entry->action = ScorePacketEntryAction::CHANGE_FAKE_PLAYER;
				$session->sendDataPacket(SetScorePacket::create([$entry]));
			}else{
				$entry->type = ScorePacketEntry::TYPE_FAKE_PLAYER;
				$session->sendDataPacket(SetScorePacket::create(SetScorePacket::TYPE_CHANGE, [$entry]));
			}
		}elseif($sender instanceof Player && $command->getName() === "leave"){
			$sender->kick("Kicked by the fixture");
		}elseif($command->getName() === "broken"){
			$this->getLogger()->error("Fixture failure");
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
