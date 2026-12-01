<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Environments\Application\Command\EnvironmentNotConfigured;
use App\Environments\Application\Command\EnvironmentStep;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Domain\Environment\ProjectSetup;
use App\Environments\Domain\Environment\Service;
use App\Hosts\Application\Query\FindHostQuery;
use App\Hosts\Application\Query\HostView;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles ShowEnvironmentQuery.
 */
#[AsQueryHandler]
final readonly class ShowEnvironmentHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private ProjectContainers $containers,
		private QueryBus $queries,
		private Clock $clock,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 */
	public function __invoke(ShowEnvironmentQuery $query): EnvironmentView
	{
		$environment = $this->step->environmentOf($query->project);
		$host = $this->queries->ask(new FindHostQuery($environment->hostId()), HostView::class);
		$running = null;
		if ($query->askHost) {
			try {
				$running = $this->containers->isRunning(EnvironmentSpec::of($environment));
			} catch (DomainException|\RuntimeException) {
				$running = null;
			}
		}

		return new EnvironmentView(
			$environment->projectKey(),
			$host->key,
			$environment->providerKey(),
			$environment->repository()->sshAddress(),
			$environment->repository()->deployKeyPage(),
			$environment->packages(),
			$environment->limits(),
			$environment->setupCommand(),
			$environment->startCommand(),
			$environment->stage()->value,
			$environment->deployKey(),
			$environment->containerName(),
			$running,
			$environment->lastFailure(),
			$environment->lastFailureAt(),
			$environment->isBusy($this->clock->now()) ? $environment->activity() : null,
			$environment->activityStartedAt(),
			$environment->activityLog(),
			$environment->stopCommand(),
			$environment->commandsFrom(),
			array_map(static fn (ProjectSetup $setup): array => $setup->toArray(), $environment->setups()),
			$environment->missingPackages(),
			array_map(static fn (Service $service): array => $service->toArray(), $environment->services()),
			$host->address,
		);
	}
}
