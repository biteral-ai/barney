<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Persistence;

use App\Environments\Application\Port\WatchedContainer;
use App\Environments\Application\Port\WatchedContainers;
use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\Stage;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

/**
 * Environments, Infrastructure: the watched containers from the database. The read refreshes the
 * environments already in memory, so a process that runs for hours sees each change.
 */
final readonly class DoctrineWatchedContainers implements WatchedContainers
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function all(): array
	{
		/** @var list<Environment> $environments */
		$environments = $this->entities->createQuery('SELECT e FROM '.Environment::class.' e WHERE e.stage <> :described ORDER BY e.projectKey')
			->setParameter('described', Stage::Configured->value)
			->setHint(Query::HINT_REFRESH, true)
			->getResult();

		return array_map(static fn (Environment $environment): WatchedContainer => new WatchedContainer($environment->projectKey(), $environment->hostId(), $environment->containerName()), $environments);
	}
}
