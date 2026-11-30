<?php

declare(strict_types=1);

namespace App\Runs\Infrastructure\Persistence;

use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Runs\Domain\Turn\TurnStatus;
use App\Shared\Domain\Identifier\ProjectId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Runs, Infrastructure: turns in the database (table `runs_turn`).
 */
final readonly class DoctrineTurnRepository implements TurnRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function add(Turn $turn): void
	{
		$this->entities->persist($turn);
		$this->entities->flush();
	}

	public function save(Turn $turn): void
	{
		$this->entities->flush();
	}

	public function find(TurnId $id): ?Turn
	{
		return $this->entities->find(Turn::class, $id);
	}

	public function anyRunningIn(string $projectKey): bool
	{
		return null !== $this->entities->getRepository(Turn::class)->findOneBy(['projectKey' => $projectKey, 'status' => TurnStatus::Running->value]);
	}

	public function anyOpenIn(ProjectId $projectId): bool
	{
		return 0 < (int) $this->entities->createQueryBuilder()
			->select('COUNT(turn)')->from(Turn::class, 'turn')
			->where('turn.projectId = :project')
			->andWhere('turn.status IN (:open)')
			->setParameter('project', $projectId, 'project_id')
			->setParameter('open', [TurnStatus::Queued->value, TurnStatus::Running->value])
			->getQuery()
			->getSingleScalarResult();
	}

	public function removeOfProject(ProjectId $projectId): void
	{
		$this->entities->createQueryBuilder()
			->delete(Turn::class, 'turn')
			->where('turn.projectId = :project')
			->setParameter('project', $projectId, 'project_id')
			->getQuery()
			->execute();
	}

	public function stale(\DateTimeImmutable $startedBefore, \DateTimeImmutable $queuedBefore): array
	{
		/** @var list<Turn> $turns */
		$turns = $this->entities->createQueryBuilder()
			->select('turn')->from(Turn::class, 'turn')
			->where('(turn.status = :running AND turn.startedAt < :startedBefore) OR (turn.status = :queued AND turn.queuedAt < :queuedBefore)')
			->setParameter('running', TurnStatus::Running->value)
			->setParameter('queued', TurnStatus::Queued->value)
			->setParameter('startedBefore', $startedBefore, 'datetime_immutable')
			->setParameter('queuedBefore', $queuedBefore, 'datetime_immutable')
			->getQuery()->getResult();

		return $turns;
	}

	public function ofJob(string $jobId): array
	{
		return array_values($this->entities->getRepository(Turn::class)->findBy(['jobId' => $jobId], ['queuedAt' => 'ASC']));
	}

	public function removeOfJob(ProjectId $projectId, string $jobId): void
	{
		$this->entities->createQueryBuilder()
			->delete(Turn::class, 'turn')
			->where('turn.projectId = :project')
			->andWhere('turn.jobId = :job')
			->setParameter('project', $projectId, 'project_id')
			->setParameter('job', $jobId)
			->getQuery()
			->execute();
	}
}
