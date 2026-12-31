<?php

declare(strict_types=1);

use Newlandpe\AxolotlTest\ServerTestCase;

final class ErrorTest extends ServerTestCase{

	public function testLoggedErrorFailsTheTest() : void{
		$this->join()->command("broken");
	}
}
