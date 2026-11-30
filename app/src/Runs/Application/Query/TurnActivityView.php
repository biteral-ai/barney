<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

/**
 * Runs, Application read model: the turns open now, oldest first, and the ones that ended since
 * the time asked, in the order they ended.
 */
final readonly class TurnActivityView
{
	/**
	 * @param list<OpenTurnView>  $open
	 * @param list<EndedTurnView> $ended
	 */
	public function __construct(
		public array $open,
		public array $ended,
	) {
	}
}
