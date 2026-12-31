<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Player;

use Newlandpe\AxolotlTest\Environment;
use Newlandpe\AxolotlTest\ServerTestCase;
use PHPUnit\Framework\AssertionFailedError;
use pocketmine\form\Form;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\inventory\transaction\InventoryTransaction;
use pocketmine\inventory\transaction\TransactionCancelledException;
use pocketmine\lang\Translatable;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\DisconnectPacket;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

/** A real player that remembers what the server sends to it. */
class TestPlayer extends Player{
	use HudState;
	use Movement;
	use ScreenExpectations;

	/** @var list<string> */
	private array $receivedMessages = [];
	private int $messageCursor = 0;
	/** @var list<Form> */
	private array $receivedForms = [];
	private int $formCursor = 0;
	private ?ServerTestCase $testCase = null;
	/** @var array<string, int> */
	private array $packetCursors = [];

	private ?NetworkSession $recordedSession = null;

	public function bind(ServerTestCase $testCase) : void{
		$this->recordedSession = $this->getNetworkSession();
		$this->testCase = $testCase;
	}

	public function sendMessage(Translatable|string $message) : void{
		$text = $message instanceof Translatable ? $this->getLanguage()->translate($message) : $message;
		$this->receivedMessages[] = TextFormat::clean($text);
		parent::sendMessage($message);
	}

	public function sendForm(Form $form) : void{
		$this->receivedForms[] = $form;
		parent::sendForm($form);
	}

	/** @return list<string> */
	public function messages() : array{
		return $this->receivedMessages;
	}

	public function hasSpawned() : bool{
		return $this->spawned;
	}

	/** Waits for a message received after the previous match. */
	public function expectMessage(string $part, int $timeout = 100) : void{
		$this->await(function() use ($part) : bool{
			for($i = $this->messageCursor, $count = count($this->receivedMessages); $i < $count; ++$i){
				if(str_contains($this->receivedMessages[$i], $part)){
					$this->messageCursor = $i + 1;
					return true;
				}
			}
			return false;
		}, $timeout, "message \"$part\"");
	}

	public function expectForm(string $title, int $timeout = 100) : TestForm{
		$match = null;
		$this->await(function() use ($title, &$match) : bool{
			for($i = $this->formCursor, $count = count($this->receivedForms); $i < $count; ++$i){
				$form = new TestForm($this, $this->receivedForms[$i]);
				if($form->title() === $title){
					$this->formCursor = $i + 1;
					$match = $form;
					return true;
				}
			}
			return false;
		}, $timeout, "form \"$title\"");

		return $match;
	}

	/** The text of the disconnection screen, or null while still connected. */
	public function disconnectReason() : ?string{
		foreach($this->packets(DisconnectPacket::class) as $packet){
			return TextFormat::clean((string) $packet->message);
		}
		return null;
	}

	/** Waits until the server disconnects the player with a reason containing the given text. */
	public function expectDisconnect(string $part, int $timeout = 100) : void{
		$this->expectPacket(
			DisconnectPacket::class,
			fn(DisconnectPacket $packet) => str_contains(TextFormat::clean((string) $packet->message), $part),
			$timeout,
			"disconnection \"$part\""
		);
	}

	/**
	 * @template T of ClientboundPacket
	 * @param class-string<T>|null $class
	 *
	 * @return ($class is null ? list<ClientboundPacket> : list<T>)
	 */
	public function packets(?string $class = null) : array{
		$packets = Environment::$packets?->of($this->recordedSession ?? $this->getNetworkSession()) ?? [];
		return $class === null ? $packets : array_values(array_filter($packets, fn(ClientboundPacket $packet) => $packet instanceof $class));
	}

	/**
	 * Waits for a packet of the given class received after the previous match.
	 *
	 * @template T of ClientboundPacket
	 * @param class-string<T>         $class
	 * @param (callable(T): bool)|null $filter
	 *
	 * @return T
	 */
	public function expectPacket(string $class, ?callable $filter = null, int $timeout = 100, ?string $what = null, ?string $cursor = null) : ClientboundPacket{
		$cursor ??= $class;
		$match = null;
		$this->await(function() use ($class, $filter, $cursor, &$match) : bool{
			$packets = $this->packets($class);
			for($i = $this->packetCursors[$cursor] ?? 0, $count = count($packets); $i < $count; ++$i){
				if($filter === null || $filter($packets[$i])){
					$this->packetCursors[$cursor] = $i + 1;
					$match = $packets[$i];
					return true;
				}
			}
			return false;
		}, $timeout, $what ?? "packet $class");

		return $match;
	}

	/** The server takes a limited number of messages per tick, so wait for the next one when out. */
	public function chat(string $message) : bool{
		if($this->messageCounter <= 0 && \Fiber::getCurrent() !== null){
			$this->testCase()->waitTicks(1);
		}
		return parent::chat($message);
	}

	/** Runs a command the way a client does, without the leading slash. */
	public function command(string $line) : bool{
		return $this->chat("/" . $line);
	}

	public function quit() : void{
		$this->getNetworkSession()->onClientDisconnect("Test player left");
	}

	public function interactBlock(Vector3 $pos, int $face = Facing::UP, Vector3 $clickOffset = new Vector3(0.5, 1.0, 0.5)) : bool{
		return parent::interactBlock($pos, $face, $clickOffset);
	}

	public function window() : ?Inventory{
		return $this->getCurrentWindow();
	}

	/**
	 * Left-clicks a slot of the open window: swaps it with the cursor.
	 *
	 * @return bool false if a listener cancelled the transaction
	 */
	public function clickSlot(int $slot) : bool{
		$window = $this->getCurrentWindow() ?? throw new \LogicException("No window is open");
		$cursor = $this->getCursorInventory();
		$clicked = $window->getItem($slot);
		$held = $cursor->getItem(0);
		if($clicked->isNull() && $held->isNull()){
			throw new \LogicException("Slot $slot and the cursor are both empty");
		}
		try{
			(new InventoryTransaction($this, [
				new SlotChangeAction($window, $slot, $clicked, $held),
				new SlotChangeAction($cursor, 0, $held, $clicked)
			]))->execute();
		}catch(TransactionCancelledException){
			return false;
		}
		return true;
	}

	public function closeWindow() : void{
		$this->removeCurrentWindow();
	}

	/** Adds what the player did receive to the timeout failure. */
	private function await(callable $condition, int $timeout, string $what) : void{
		try{
			$this->testCase()->waitUntil($condition, $timeout, $what);
		}catch(AssertionFailedError $e){
			throw new AssertionFailedError($e->getMessage() . "\nReceived messages:\n  " . implode("\n  ", $this->receivedMessages));
		}
	}

	private function testCase() : ServerTestCase{
		return $this->testCase ?? throw new \LogicException("The player is not bound to a test case");
	}
}
