<?php

declare(strict_types=1);

use Newlandpe\PmmpTest\ServerTestCase;

final class HangTest extends ServerTestCase{

	public function testNeverReturns() : void{
		//blocks the server thread, which no tick-based timeout can interrupt
		while(true){
			usleep(100_000);
		}
	}
}
