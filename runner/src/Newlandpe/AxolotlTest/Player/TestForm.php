<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Player;

use pocketmine\form\Form;

final class TestForm{

	/** @var array<string, mixed> */
	private array $data;

	public function __construct(private TestPlayer $player, private Form $form){
		$this->data = json_decode(json_encode($form, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
	}

	public function title() : string{
		return (string) ($this->data["title"] ?? "");
	}

	/** @return array<string, mixed> */
	public function data() : array{
		return $this->data;
	}

	/** Presses the first button whose label contains the given text. */
	public function click(string $label) : void{
		foreach(array_values($this->data["buttons"] ?? []) as $index => $button){
			if(str_contains((string) ($button["text"] ?? ""), $label)){
				$this->submit($index);
				return;
			}
		}
		throw new \InvalidArgumentException("Form \"{$this->title()}\" has no button \"$label\"");
	}

	public function submit(mixed $response) : void{
		$this->form->handleResponse($this->player, $response);
	}
}
