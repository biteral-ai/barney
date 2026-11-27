<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;
use App\Providers\Application\Query\ProviderImageQuery;
use App\Providers\Application\Query\ProviderImageView;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles CreateEnvironmentCommand. The image gets the environment's AI
 * program as its provider describes it. A failure is kept on the environment and thrown again for
 * the caller to show.
 */
#[AsCommandHandler]
final readonly class CreateEnvironmentHandler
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
	 * @throws ContainerFailure
	 */
	public function __invoke(CreateEnvironmentCommand $command): string
	{
		$environment = $this->step->environmentOf($command->project);
		$provider = $environment->providerKey();
		$spec = EnvironmentSpec::of($environment, null === $provider ? '' : $this->queries->ask(new ProviderImageQuery($provider), ProviderImageView::class)->instructions);
		try {
			$this->containers->create($spec);
			$key = $this->containers->deployKey($spec);
		} catch (ContainerFailure $failure) {
			$environment->failed($failure->getMessage(), $this->clock->now());
			$this->step->save($environment);
			throw $failure;
		}
		$environment->containerCreated($key);
		$this->step->save($environment);

		return $key;
	}
}
