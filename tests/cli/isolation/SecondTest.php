<?php

declare(strict_types=1);

use Newlandpe\AxolotlTest\ServerTestCase;

final class SecondTest extends ServerTestCase{

	public function testNothingIsLeftByAnotherFile() : void{
		$marker = $this->plugin()->getDataFolder() . "marker";
		self::assertFileDoesNotExist($marker);

		file_put_contents($marker, "");
	}
}
