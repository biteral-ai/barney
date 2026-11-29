<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Runs, Application: handles ProviderCheckQuery.
 */
#[AsQueryHandler]
final readonly class ProviderCheckHandler
{
	public function __construct(private TurnRepository $turns)
	{
	}

	public function __invoke(ProviderCheckQuery $query): ProviderCheckView
	{
		$turn = $this->turns->lastCheckOf($query->provider);
		if (null === $turn) {
			return new ProviderCheckView('none');
		}

		return new ProviderCheckView($turn->status()->value, $turn->projectKey(), $turn->reply(), $turn->failure(), $turn->totalTokens());
	}
}
