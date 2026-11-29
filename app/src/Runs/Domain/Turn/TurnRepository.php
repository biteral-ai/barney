<?php

declare(strict_types=1);

namespace App\Runs\Domain\Turn;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Runs, Domain port: where turns are kept.
 */
interface TurnRepository
{
	public function add(Turn $turn): void;

	public function save(Turn $turn): void;

	public function find(TurnId $id): ?Turn;

	/**
	 * The last check of a provider, if it was ever checked.
	 */
	public function lastCheckOf(string $provider): ?Turn;

	/**
	 * The job's turns, oldest first.
	 *
	 * @return list<Turn>
	 */
	public function ofJob(string $jobId): array;

	/**
	 * Deletes every turn of the job, for good. Its tokens leave the ledger with it.
	 */
	public function removeOfJob(ProjectId $projectId, string $jobId): void;
}
