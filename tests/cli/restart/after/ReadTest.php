<?php

declare(strict_types=1);

use Newlandpe\AxolotlTest\ServerTestCase;

final class ReadTest extends ServerTestCase{

	public function testDataSurvivesARestart() : void{
		$marker = (string) file_get_contents($this->plugin()->getDataFolder() . "marker");

		self::assertNotSame("", $marker);
		self::assertNotSame((string) getmypid(), $marker, "the server was not restarted");
	}
}
