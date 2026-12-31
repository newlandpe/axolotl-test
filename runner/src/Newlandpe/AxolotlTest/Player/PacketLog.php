<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Player;

use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\ClientboundPacket;

/** Every packet the server addressed to a test session, in order. */
final class PacketLog{

	/** @var \WeakMap<NetworkSession, list<ClientboundPacket>> */
	private \WeakMap $packets;

	public function __construct(){
		$this->packets = new \WeakMap();
	}

	public function add(NetworkSession $session, ClientboundPacket $packet) : void{
		$packets = $this->packets[$session] ?? [];
		$packets[] = $packet;
		$this->packets[$session] = $packets;
	}

	/** @return list<ClientboundPacket> */
	public function of(NetworkSession $session) : array{
		return $this->packets[$session] ?? [];
	}
}
