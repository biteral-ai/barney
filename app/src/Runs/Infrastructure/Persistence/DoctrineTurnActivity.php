<?php

declare(strict_types=1);

namespace App\Runs\Infrastructure\Persistence;

use App\Runs\Application\Port\TurnActivity;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

/**
 * Runs, Infrastructure: TurnActivity from table `runs_turn`. The reads refresh turns already in
 * memory, so the answer is the database's as it is now.
 */
final readonly class DoctrineTurnActivity implements TurnActivity
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function open(): array
	{
		/** @var list<Turn> $turns */
		$turns = $this->entities->createQuery('SELECT t FROM '.Turn::class.' t WHERE t.status IN (:open) ORDER BY t.queuedAt')
			->setParameter('open', [TurnStatus::Queued->value, TurnStatus::Running->value])
			->setHint(Query::HINT_REFRESH, true)
			->getResult();

		return $turns;
	}

	public function endedSince(\DateTimeImmutable $since): array
	{
		/** @var list<Turn> $turns */
		$turns = $this->entities->createQuery('SELECT t FROM '.Turn::class.' t WHERE t.endedAt >= :since ORDER BY t.endedAt')
			->setParameter('since', $since, 'datetime_immutable')
			->setHint(Query::HINT_REFRESH, true)
			->getResult();

		return $turns;
	}
}
