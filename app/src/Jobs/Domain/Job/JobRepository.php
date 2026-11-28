<?php

declare(strict_types=1);

namespace App\Jobs\Domain\Job;

use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Domain port: where jobs are kept.
 *
 * Every read takes the project: a job is never found outside its own project, which is what keeps
 * one project's work from ever showing in another's.
 */
interface JobRepository
{
	public function save(Job $job): void;

	/**
	 * @throws NotFound when there is no such job in this project
	 */
	public function get(JobId $id, ProjectId $projectId): Job;

	/**
	 * All the project's jobs, archived ones included, the latest activity first.
	 *
	 * @return list<Job>
	 */
	public function in(ProjectId $projectId): array;

	/**
	 * Deletes the job for good. What other contexts hold about it goes with JobDeleted.
	 */
	public function remove(Job $job): void;
}
