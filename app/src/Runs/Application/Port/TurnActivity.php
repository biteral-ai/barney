<?php

declare(strict_types=1);

namespace App\Runs\Application\Port;

use App\Runs\Domain\Turn\Turn;

/**
 * Runs, Application port: the turns the dashboard follows, read afresh on every call.
 */
interface TurnActivity
{
	/**
	 * Every turn queued or running, of any project, oldest first.
	 *
	 * @return list<Turn>
	 */
	public function open(): array;

	/**
	 * Every turn that ended since then (finished or failed), with the tokens it used.
	 *
	 * @return list<Turn>
	 */
	public function endedSince(\DateTimeImmutable $since): array;
}
