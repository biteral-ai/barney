<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

/**
 * Environments, Application read model: a project's environment, and whether its container runs.
 */
final readonly class EnvironmentView
{
	/**
	 * @param list<string>                                                                                                                     $packages
	 * @param list<string>                                                                                                                     $limits
	 * @param list<array{kind: string, file: string, setup: ?string, start: ?string, stop: ?string, packages: list<string>}>                   $setups          the ways the repository offers, as found at the last clone
	 * @param list<string>                                                                                                                     $missingPackages the packages the chosen commands need that the environment lacks
	 * @param list<array{name: string, port: int, names: list<string>, secure: bool, exposed: bool, found: bool, local: bool, hostPort: ?int}> $services        the services that can be reached from outside
	 * @param string                                                                                                                           $hosting         where the repository is kept, a RepositoryHosting
	 * @param array{type: string, fingerprint: string}|null                                                                                    $offeredHostKey  the key read from a server of the owner's own, waiting for their word
	 * @param list<array{path: string, readBy: ?string, template: ?string, savedAt: ?\DateTimeImmutable}>                                      $files           the files the project needs and those Barney keeps for it (savedAt), never their contents
	 * @param list<string>                                                                                                                     $missingFiles    the files the project cannot run without that Barney does not keep
	 */
	public function __construct(
		public string $project,
		public string $host,
		public ?string $provider,
		public string $repository,
		public ?string $deployKeyPage,
		public array $packages,
		public array $limits,
		public ?string $setupCommand,
		public ?string $startCommand,
		public string $stage,
		public ?string $deployKey,
		public string $container,
		public ?bool $running,
		public ?string $lastFailure,
		public ?\DateTimeImmutable $lastFailureAt,
		public ?string $activity = null,
		public ?\DateTimeImmutable $activityStartedAt = null,
		public string $activityLog = '',
		public ?string $stopCommand = null,
		public ?string $commandsFrom = null,
		public array $setups = [],
		public array $missingPackages = [],
		public array $services = [],
		public string $hostAddress = '',
		public string $hosting = 'github',
		public string $sshUser = '',
		public string $sshServer = '',
		public ?array $offeredHostKey = null,
		public array $files = [],
		public array $missingFiles = [],
	) {
	}
}
