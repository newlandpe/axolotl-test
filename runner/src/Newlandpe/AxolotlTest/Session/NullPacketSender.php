<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Session;

use pocketmine\network\mcpe\PacketSender;

/** Discards everything the server sends: there is no client on the other side. */
final class NullPacketSender implements PacketSender{

	public function send(string $payload, bool $immediate, ?int $receiptId) : void{}

	public function close(string $reason = "unknown reason") : void{}
}
