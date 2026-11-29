<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Environments\Application\Port\FiguresStore;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles ContainerFiguresQuery.
 */
#[AsQueryHandler]
final readonly class ContainerFiguresHandler
{
	/** The sampler saves every two seconds: this much older, it has stopped. */
	public const int CURRENT_FOR = 15;

	public function __construct(
		private FiguresStore $store,
		private Clock $clock,
	) {
	}

	public function __invoke(ContainerFiguresQuery $query): ContainerFiguresView
	{
		$figures = $this->store->latest();

		return new ContainerFiguresView($figures, null !== $figures && $this->clock->now()->getTimestamp() - $figures->takenAt->getTimestamp() <= self::CURRENT_FOR);
	}
}
