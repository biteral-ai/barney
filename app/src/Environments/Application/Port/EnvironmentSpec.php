<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\Service;

/**
 * Environments, Application: everything a host needs to know to build and run one environment.
 */
final readonly class EnvironmentSpec
{
	/**
	 * @param list<string>                                      $packages
	 * @param list<string>                                      $limits
	 * @param array{docker: string, work: string, home: string} $volumes
	 * @param list<array{host: int, container: int}>            $published the ports published on the work host, each to one in the container
	 */
	public function __construct(
		public string $hostId,
		public string $projectKey,
		public string $containerName,
		public string $imageName,
		public array $volumes,
		public string $workingDirectory,
		public string $repository,
		public array $packages,
		public array $limits,
		public string $providerImage = '',
		public array $published = [],
	) {
	}

	/**
	 * @param string $providerImage the Dockerfile lines that install the environment's AI program
	 */
	public static function of(Environment $environment, string $providerImage = ''): self
	{
		return new self(
			$environment->hostId(),
			$environment->projectKey(),
			$environment->containerName(),
			$environment->imageName(),
			$environment->volumes(),
			$environment->workingDirectory(),
			$environment->repository()->sshAddress(),
			$environment->packages(),
			$environment->limits(),
			$providerImage,
			array_values(array_map(
				static fn (Service $service): array => ['host' => (int) $service->hostPort, 'container' => $service->port],
				array_filter($environment->services(), static fn (Service $service): bool => $service->byPort() && null !== $service->hostPort),
			)),
		);
	}
}
