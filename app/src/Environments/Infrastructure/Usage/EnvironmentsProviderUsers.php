<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Usage;

use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Providers\Application\Port\ProviderUsers;
use App\Shared\Application\Bus\QueryBus;

/**
 * Environments, Infrastructure: Providers' ProviderUsers, answered from the environments.
 */
final readonly class EnvironmentsProviderUsers implements ProviderUsers
{
	public function __construct(
		private EnvironmentRepository $environments,
		private QueryBus $queries,
	) {
	}

	public function projectsUsing(string $provider): array
	{
		$keys = [];
		foreach ($this->environments->all() as $environment) {
			if ($provider === $environment->providerKey()) {
				$keys[] = $environment->projectKey();
			}
		}

		return ProjectNames::of($keys, $this->queries->ask(new ListProjectsQuery(), ProjectsView::class));
	}
}
