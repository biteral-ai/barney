<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Environments\Application\Command\EnvironmentNotConfigured;
use App\Environments\Application\Command\EnvironmentStep;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\GitHostings;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\NeededFile;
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
		private GitHostings $hostings,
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

		$repository = $environment->repository();
		$offered = $environment->offeredHostKey();

		return new EnvironmentView(
			$environment->projectKey(),
			$host->key,
			$environment->providerKey(),
			$repository->sshAddress(),
			$this->hostings->for($repository->hosting)->deployKeyPage($repository),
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
			$repository->hosting->value,
			$repository->address->user,
			$repository->address->host,
			null === $offered ? null : ['type' => $offered->type, 'fingerprint' => $offered->fingerprint()],
			self::files($environment),
			array_map(static fn (NeededFile $file): string => $file->path, $environment->missingFiles()),
		);
	}

	/**
	 * The files the project needs, in the order found, then the other private files Barney keeps:
	 * their paths, why they are needed, and when kept, when they were saved.
	 *
	 * @return list<array{path: string, readBy: ?string, template: ?string, savedAt: ?\DateTimeImmutable}>
	 */
	private static function files(Environment $environment): array
	{
		$files = [];
		foreach ($environment->neededFiles() as $needed) {
			$files[$needed->path] = ['path' => $needed->path, 'readBy' => $needed->readBy, 'template' => $needed->template, 'savedAt' => $environment->privateFile($needed->path)?->savedAt];
		}
		foreach ($environment->privateFiles() as $kept) {
			$files[$kept->path] ??= ['path' => $kept->path, 'readBy' => null, 'template' => null, 'savedAt' => $kept->savedAt];
		}

		return array_values($files);
	}
}
