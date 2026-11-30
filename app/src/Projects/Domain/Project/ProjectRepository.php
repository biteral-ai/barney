<?php

declare(strict_types=1);

namespace App\Projects\Domain\Project;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Projects, Domain port: where projects are kept.
 */
interface ProjectRepository
{
	/**
	 * @throws DuplicateProjectKey when another project already has this key
	 */
	public function add(Project $project): void;

	/**
	 * Keeps a change to a project that exists.
	 */
	public function save(Project $project): void;

	public function remove(Project $project): void;

	public function find(ProjectId $id): ?Project;

	public function findByKey(ProjectKey $key): ?Project;

	/**
	 * Every project, in the order they were created.
	 *
	 * @return list<Project>
	 */
	public function all(): array;
}
