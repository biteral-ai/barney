<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Usage;

use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Hosts\Application\Port\HostUsers;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Shared\Application\Bus\QueryBus;

/**
 * Environments, Infrastructure: Hosts' HostUsers, answered from the environments.
 */
final readonly class EnvironmentsHostUsers implements HostUsers
{
	public function __construct(
		private EnvironmentRepository $environments,
		private QueryBus $queries,
	) {
	}

	public function projectsOn(string $hostId): array
	{
		$keys = [];
		foreach ($this->environments->all() as $environment) {
			if ($hostId === $environment->hostId()) {
				$keys[] = $environment->projectKey();
			}
		}

		return ProjectNames::of($keys, $this->queries->ask(new ListProjectsQuery(), ProjectsView::class));
	}
}
