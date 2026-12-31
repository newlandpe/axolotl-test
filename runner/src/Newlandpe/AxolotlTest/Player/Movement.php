<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Player;

use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Vector3;

/**
 * Plays the client's part in movement. The server trusts player positions, so
 * block collisions, gravity and stepping up are applied here, one move per tick,
 * before handleMovement(). Swimming, climbing and knockback are not simulated.
 */
trait Movement{

	private const RESTING_MOTION = -0.0784;
	private const STEP_HEIGHT = 0.6;

	private float $verticalMotion = self::RESTING_MOTION;

	/**
	 * Walks straight towards the target, following the ground.
	 *
	 * @return bool false if a block or a listener stopped the player
	 */
	public function walkTo(Vector3 $target, float $speed = 0.25) : bool{
		$remaining = $this->horizontalDistance($target);
		while($remaining > 0.01){
			$position = $this->getPosition();
			$step = min($speed, $remaining) / $remaining;
			$this->moveStep(($target->x - $position->x) * $step, ($target->z - $position->z) * $step);

			$left = $this->horizontalDistance($target);
			if($left > $remaining - 0.001){
				return false;
			}
			$remaining = $left;
		}
		return true;
	}

	/** Jumps on the spot and waits until the player lands. */
	public function jumpInPlace() : void{
		$this->jump();
		$this->verticalMotion = 0.42;
		$this->fall();
	}

	/** Lets gravity act until the player lands. Needed after a teleport into the air. */
	public function fall(int $maxTicks = 200) : void{
		for($tick = 0; $tick < $maxTicks; ++$tick){
			if($this->moveStep(0.0, 0.0)){
				return;
			}
		}
		throw new \RuntimeException("Did not land within $maxTicks ticks");
	}

	/** @return bool whether the player ended the tick standing on something */
	private function moveStep(float $dx, float $dz) : bool{
		$dy = $this->verticalMotion;
		$move = $this->collide($this->getBoundingBox(), $dx, $dy, $dz);
		$landed = $dy < 0 && $move->y > $dy + 1e-9;

		if($landed && (abs($move->x - $dx) > 1e-9 || abs($move->z - $dz) > 1e-9)){
			$raised = clone $this->getBoundingBox();
			$up = $this->collide($raised, 0.0, self::STEP_HEIGHT, 0.0)->y;
			$across = $this->collide($raised->offset(0, $up, 0), $dx, 0.0, $dz);
			$down = $this->collide($raised->offset($across->x, 0, $across->z), 0.0, -$up, 0.0)->y;
			if($across->x ** 2 + $across->z ** 2 > $move->x ** 2 + $move->z ** 2){
				$move = new Vector3($across->x, $up + $down, $across->z);
			}
		}

		$this->handleMovement($this->getPosition()->addVector($move));
		$this->verticalMotion = $landed ? self::RESTING_MOTION : ($dy - 0.08) * 0.98;
		$this->testCase()->waitTicks(1);
		return $landed;
	}

	/** How far the box can get before it hits a block. */
	private function collide(AxisAlignedBB $box, float $dx, float $dy, float $dz) : Vector3{
		$box = clone $box;
		$blocks = $this->getWorld()->getBlockCollisionBoxes($box->addCoord($dx, $dy, $dz));

		foreach($blocks as $block){
			$dy = $block->calculateYOffset($box, $dy);
		}
		$box->offset(0, $dy, 0);
		foreach($blocks as $block){
			$dx = $block->calculateXOffset($box, $dx);
		}
		$box->offset($dx, 0, 0);
		foreach($blocks as $block){
			$dz = $block->calculateZOffset($box, $dz);
		}

		return new Vector3($dx, $dy, $dz);
	}

	private function horizontalDistance(Vector3 $target) : float{
		$position = $this->getPosition();
		return sqrt(($target->x - $position->x) ** 2 + ($target->z - $position->z) ** 2);
	}
}
