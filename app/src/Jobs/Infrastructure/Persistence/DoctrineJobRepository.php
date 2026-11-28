<?php

declare(strict_types=1);

namespace App\Jobs\Infrastructure\Persistence;

use App\Jobs\Domain\Job\Job;
use App\Jobs\Domain\Job\JobId;
use App\Jobs\Domain\Job\JobRepository;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Jobs, Infrastructure: jobs in the database (table `jobs_job`).
 *
 * Every read filters by project in the query itself, never after loading, so a job of another
 * project is never even read.
 */
final readonly class DoctrineJobRepository implements JobRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function save(Job $job): void
	{
		$this->entities->persist($job);
		$this->entities->flush();
	}

	public function get(JobId $id, ProjectId $projectId): Job
	{
		$job = $this->entities->getRepository(Job::class)->findOneBy(['id' => $id, 'projectId' => $projectId]);

		return $job ?? throw new NotFound('No such job.');
	}

	public function in(ProjectId $projectId): array
	{
		/** @var list<Job> $jobs */
		$jobs = $this->entities->getRepository(Job::class)->findBy(['projectId' => $projectId], ['lastActivityAt' => 'DESC']);

		return $jobs;
	}

	public function remove(Job $job): void
	{
		$this->entities->remove($job);
		$this->entities->flush();
	}
}
