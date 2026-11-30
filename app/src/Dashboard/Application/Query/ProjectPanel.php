<?php

declare(strict_types=1);

namespace App\Dashboard\Application\Query;

use App\Environments\Application\Figures\ProjectFigures;

/**
 * Dashboard, Application read model: one project.
 *
 * - `stage`, `building` (the environment's step under way, or null), `failure` (its last, while it
 *   stands) and `host`: its environment, null fields when it has none;
 * - `waiting`: its jobs whose turn is the person's;
 * - `turns`: the agents' turns open in it, answers first;
 * - `figures`: what its containers use, null without current figures.
 */
final readonly class ProjectPanel
{
	/**
	 * @param list<TurnPanel> $turns
	 */
	public function __construct(
		public string $id,
		public string $key,
		public string $name,
		public ?string $logo,
		public ?string $provider,
		public ?string $host,
		public ?string $stage,
		public ?string $building,
		public ?string $failure,
		public int $waiting,
		public array $turns,
		public int $tokens,
		public ?\DateTimeImmutable $lastTurnEndedAt,
		public ?ProjectFigures $figures,
	) {
	}
}
