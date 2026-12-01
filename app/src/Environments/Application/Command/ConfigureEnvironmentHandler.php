<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\GitHostings;
use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\EnvironmentId;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Hosts\Application\Query\FindHostQuery;
use App\Hosts\Application\Query\HostView;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
use App\Providers\Application\Query\FindProviderQuery;
use App\Providers\Application\Query\ProviderView;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles ConfigureEnvironmentCommand. The project, the host and the
 * provider are found through their own contexts' queries; the repository, given by any address
 * that names it, through the hosting that keeps it (GitHostings).
 */
#[AsCommandHandler]
final readonly class ConfigureEnvironmentHandler
{
	public function __construct(
		private EnvironmentRepository $environments,
		private QueryBus $queries,
		private Clock $clock,
		private GitHostings $hostings,
	) {
	}

	/**
	 * @throws NotFound
	 * @throws \InvalidArgumentException
	 */
	public function __invoke(ConfigureEnvironmentCommand $command): void
	{
		$project = $this->queries->ask(new FindProjectByKeyQuery($command->project), ProjectView::class);
		$host = $this->queries->ask(new FindHostQuery($command->host), HostView::class);
		$provider = null === $command->provider ? null : $this->queries->ask(new FindProviderQuery($command->provider), ProviderView::class)->key;
		$repository = $this->hostings->read($command->repository);
		$projectId = ProjectId::fromString($project->id);
		$now = $this->clock->now();

		$environment = $this->environments->ofProject($projectId);
		if (null === $environment) {
			$this->environments->add(Environment::configure(EnvironmentId::generate(), $projectId, $project->key, $host->id, $provider, $repository, $command->packages, $command->limits, $command->setupCommand, $command->startCommand, $now));

			return;
		}
		$environment->reconfigure($host->id, $provider, $repository, $command->packages, $command->limits, $command->setupCommand, $command->startCommand, $now);
		$this->environments->save($environment);
	}
}
