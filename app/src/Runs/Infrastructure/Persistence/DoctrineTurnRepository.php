<?php

declare(strict_types=1);

namespace App\Runs\Infrastructure\Persistence;

use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnPurpose;
use App\Runs\Domain\Turn\TurnRepository;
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

	public function lastCheckOf(string $provider): ?Turn
	{
		return $this->entities->getRepository(Turn::class)->findOneBy(['provider' => $provider, 'purpose' => TurnPurpose::Check], ['queuedAt' => 'DESC']);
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
