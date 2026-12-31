<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Session;

use Newlandpe\AxolotlTest\Player\TestPlayer;
use pocketmine\entity\Skin;
use pocketmine\event\player\PlayerPreLoginEvent;
use pocketmine\lang\KnownTranslationFactory;
use pocketmine\network\mcpe\compression\ZlibCompressor;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\PacketPool;
use pocketmine\network\mcpe\StandardEntityEventBroadcaster;
use pocketmine\network\mcpe\StandardPacketBroadcaster;
use pocketmine\player\PlayerInfo;
use pocketmine\Server;
use Ramsey\Uuid\Uuid;

/**
 * Adapter shared by PocketMine-MP and Axolotl-PM. The network handshake is skipped,
 * so the private login state is filled in through reflection.
 */
final class DefaultSessionAdapter implements SessionAdapter{

	private const VIEW_DISTANCE = 4;

	/** @var \WeakMap<NetworkSession, true> */
	private \WeakMap $sessions;

	public function __construct(private Server $server){
		$this->sessions = new \WeakMap();
	}

	public function connect(string $name, string $ip, string $locale) : NetworkSession{
		$typeConverter = TypeConverter::getInstance();
		$broadcaster = new StandardPacketBroadcaster($this->server);
		$manager = $this->server->getNetwork()->getSessionManager();
		$session = new NetworkSession(
			$this->server,
			$manager,
			PacketPool::getInstance(),
			new NullPacketSender(),
			$broadcaster,
			new StandardEntityEventBroadcaster($broadcaster, $typeConverter),
			ZlibCompressor::getInstance(),
			$typeConverter,
			$ip,
			19132
		);
		$this->sessions[$session] = true;

		$info = new PlayerInfo(
			$name,
			Uuid::uuid3(Uuid::NAMESPACE_OID, strtolower($name)),
			new Skin("Standard_Custom", str_repeat("\xff", 8192)),
			$locale
		);
		$this->write($session, "info", $info);
		$manager->markLoginReceived($session);

		$event = new PlayerPreLoginEvent($info, $session->getIp(), $session->getPort(), false);
		$this->applyServerRestrictions($event, $name, $ip);
		$event->call();
		if(!$event->isAllowed()){
			$session->disconnect($event->getFinalDisconnectReason(), $event->getFinalDisconnectScreenMessage());
			return $session;
		}

		$this->write($session, "authenticated", false);
		$this->write($session, "cachedOfflinePlayerData", $this->server->getOfflinePlayerData($name));
		$this->write($session, "loggedIn", true);
		$this->invoke($session, "createPlayer");

		return $session;
	}

	/** The checks the login handler of the core makes before firing the event. */
	private function applyServerRestrictions(PlayerPreLoginEvent $event, string $name, string $ip) : void{
		if($this->server->getNetwork()->getValidConnectionCount() > $this->server->getMaxPlayers()){
			$event->setKickFlag(PlayerPreLoginEvent::KICK_FLAG_SERVER_FULL, KnownTranslationFactory::disconnectionScreen_serverFull());
		}
		if(!$this->server->isWhitelisted($name)){
			$event->setKickFlag(PlayerPreLoginEvent::KICK_FLAG_SERVER_WHITELISTED, KnownTranslationFactory::pocketmine_disconnect_whitelisted());
		}

		$banMessage = null;
		if(($ban = $this->server->getNameBans()->getEntry($name)) !== null){
			$banMessage = $ban->getReason() === "" ? KnownTranslationFactory::pocketmine_disconnect_ban_noReason() : KnownTranslationFactory::pocketmine_disconnect_ban($ban->getReason());
		}elseif(($ban = $this->server->getIPBans()->getEntry($ip)) !== null){
			$banMessage = KnownTranslationFactory::pocketmine_disconnect_ban($ban->getReason() !== "" ? $ban->getReason() : KnownTranslationFactory::pocketmine_disconnect_ban_ip());
		}
		if($banMessage !== null){
			$event->setKickFlag(PlayerPreLoginEvent::KICK_FLAG_BANNED, $banMessage);
		}
	}

	public function advance(NetworkSession $session) : ?TestPlayer{
		$player = $session->getPlayer();
		if(!$player instanceof TestPlayer){
			return null;
		}
		if($player->hasSpawned()){
			return $player;
		}

		$handler = $session->getHandler();
		if($handler !== null && str_ends_with($handler::class, "SpawnResponsePacketHandler")){
			$this->invoke($session, "onClientSpawnResponse");
			return $player;
		}
		if($player->getViewDistance() !== self::VIEW_DISTANCE){
			$player->setViewDistance(self::VIEW_DISTANCE);
		}

		return null;
	}

	public function disconnect(NetworkSession $session) : void{
		if($session->isConnected()){
			$session->onClientDisconnect("Test player left");
		}
	}

	public function owns(NetworkSession $session) : bool{
		return isset($this->sessions[$session]);
	}

	private function write(NetworkSession $session, string $property, mixed $value) : void{
		(new \ReflectionProperty(NetworkSession::class, $property))->setValue($session, $value);
	}

	private function invoke(NetworkSession $session, string $method) : void{
		(new \ReflectionMethod(NetworkSession::class, $method))->invoke($session);
	}
}
