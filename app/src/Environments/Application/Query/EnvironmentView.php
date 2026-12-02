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
	 * @param list<array{kind: string, file: string, setup: ?string, start: ?string, stop: ?string}>                                           $setups         the ways the repository offers, as found at the last clone
	 * @param list<array{name: string, port: int, names: list<string>, secure: bool, exposed: bool, found: bool, local: bool, hostPort: ?int}> $services       the services that can be reached from outside
	 * @param string                                                                                                                           $hosting        where the repository is kept, a RepositoryHosting
	 * @param array{type: string, fingerprint: string}|null                                                                                    $offeredHostKey the key read from a server of the owner's own, waiting for their word
	 * @param list<array{path: string, readBy: ?string, template: ?string, templateText: ?string, savedAt: ?\DateTimeImmutable}>               $files          the files the project needs and those Barney keeps for it (savedAt), never their contents; `templateText` is what the repository's own template holds
	 * @param list<string>                                                                                                                     $missingFiles   the files the project cannot run without that Barney does not keep
	 * @param bool                                                                                                                             $activityQueued the step (`activity`) waits for a worker; `activityStartedAt` is null until one takes it
	 * @param bool                                                                                                                             $stopAsked      the owner asked the running step to stop
	 * @param bool                                                                                                                             $rebuildNeeded  the container waits to be built again
	 * @param list<array{kind: string, subject: ?string, evidence: string, packages: list<string>}>                                            $problems       why the last failure happened (Problem), in `lastFailureStep`, each with the packages that would cure it
	 * @param list<array{kind: string, subject: ?string, evidence: string, packages: list<string>}>                                            $foreseen       what the last look at the clone says would stop a step
	 * @param list<string>                                                                                                                     $programs       the programs the chosen commands call by name
	 * @param string                                                                                                                           $stamp          changes when what the page's forms and panes are made of changes (the stage, what the clone offers, the files, the commands): a page drawn for another stamp is stale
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
		public array $services = [],
		public string $hostAddress = '',
		public string $hosting = 'github',
		public string $sshUser = '',
		public string $sshServer = '',
		public ?array $offeredHostKey = null,
		public array $files = [],
		public array $missingFiles = [],
		public bool $activityQueued = false,
		public bool $stopAsked = false,
		public bool $rebuildNeeded = false,
		public ?string $lastFailureStep = null,
		public array $problems = [],
		public array $foreseen = [],
		public string $stamp = '',
		public array $programs = [],
	) {
	}
}
