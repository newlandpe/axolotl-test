<?php

declare(strict_types=1);

use Newlandpe\AxolotlTest\ServerTestCase;

final class WriteTest extends ServerTestCase{

	public function testDataIsWritten() : void{
		file_put_contents($this->plugin()->getDataFolder() . "marker", (string) getmypid());

		self::assertFileExists($this->plugin()->getDataFolder() . "marker");
	}
}
