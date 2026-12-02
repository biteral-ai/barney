<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Environments, Domain port: where environments are kept. A project has at most one.
 */
interface EnvironmentRepository
{
	public function add(Environment $environment): void;

	public function save(Environment $environment): void;

	public function remove(Environment $environment): void;

	/**
	 * Whether the owner asked the environment's running step to stop, as kept now: the worker
	 * doing the step asks, and another process (the owner's request) wrote it.
	 */
	public function stopAsked(Environment $environment): bool;

	public function ofProject(ProjectId $projectId): ?Environment;

	/**
	 * @return list<Environment>
	 */
	public function all(): array;
}
