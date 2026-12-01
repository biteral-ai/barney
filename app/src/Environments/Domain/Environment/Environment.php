<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Environments, Domain: the aggregate for a project's environment, the one container on a work
 * host where the project is cloned and its own Docker runs its dev services
 * (docs/decisions/2026-11-27-building-on-project-containers.md).
 *
 * It holds what the environment should be (host, AI provider, repository, extra packages, limits,
 * the project's setup and start commands) and how far it has come (Stage). The names of what it owns
 * on the host derive from the project's key, which never changes: the container `barney-<key>`,
 * its image, and three volumes (the inner Docker, the clone, the agent's home) that outlive the
 * container, so it can be recreated without losing anything.
 *
 * Invariants:
 * - one environment per project, for the project's whole life;
 * - packages are Debian package names and limits are `name=soft:hard`, so neither can carry
 *   anything else into the image or the container's settings;
 * - stages are reached in order; changing the host, packages or limits takes it back to Configured
 *   (the container must be recreated), keeping the clone;
 * - changing the AI provider keeps the stage reached: the clone, its setup and its inner Docker
 *   live on volumes the new container keeps, only the image changes; the container is marked to
 *   rebuild until it has been created again, which never takes the stage back;
 * - the last failure is kept until the next success;
 * - one piece of work at a time: a step cannot start, and the description cannot change, while
 *   another step runs, unless the other has
 *   printed nothing for fifteen minutes (its worker was stopped or died); its output is kept, the
 *   last 20 000 characters.
 */
class Environment
{
	private string $repository;

	private string $stage;

	private ?string $deployKey = null;

	private ?string $lastFailure = null;

	private ?\DateTimeImmutable $lastFailureAt = null;

	private ?string $activity = null;

	private ?\DateTimeImmutable $activityStartedAt = null;

	private ?\DateTimeImmutable $activityHeardAt = null;

	private string $activityLog = '';

	private bool $rebuildNeeded = false;

	/**
	 * @param list<string> $packages
	 * @param list<string> $limits
	 */
	private function __construct(
		private EnvironmentId $id,
		private ProjectId $projectId,
		private string $projectKey,
		private string $hostId,
		private ?string $providerKey,
		Repository $repository,
		private array $packages,
		private array $limits,
		private ?string $setupCommand,
		private ?string $startCommand,
		private \DateTimeImmutable $configuredAt,
	) {
		$this->repository = $repository->sshAddress();
		$this->stage = Stage::Configured->value;
	}

	/**
	 * @param list<string> $packages
	 * @param list<string> $limits
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function configure(
		EnvironmentId $id,
		ProjectId $projectId,
		string $projectKey,
		string $hostId,
		?string $providerKey,
		Repository $repository,
		array $packages,
		array $limits,
		?string $setupCommand,
		?string $startCommand,
		\DateTimeImmutable $now,
	): self {
		return new self($id, $projectId, $projectKey, $hostId, $providerKey, $repository, self::cleanPackages($packages), self::cleanLimits($limits), self::cleanCommand($setupCommand), self::cleanCommand($startCommand), $now);
	}

	/**
	 * @param list<string> $packages
	 * @param list<string> $limits
	 *
	 * @throws \InvalidArgumentException
	 * @throws EnvironmentBusy           while a step runs
	 */
	public function reconfigure(string $hostId, ?string $providerKey, Repository $repository, array $packages, array $limits, ?string $setupCommand, ?string $startCommand, \DateTimeImmutable $now): void
	{
		// A step under way would end on the old description and overwrite the new one.
		if ($this->isBusy($now)) {
			throw EnvironmentBusy::with((string) $this->activity);
		}
		$packages = self::cleanPackages($packages);
		$limits = self::cleanLimits($limits);
		if ($hostId !== $this->hostId || $packages !== $this->packages || $limits !== $this->limits) {
			$this->stage = Stage::Configured->value;
			$this->rebuildNeeded = false;
		}
		$this->useProvider($providerKey);
		if ($repository->sshAddress() !== $this->repository && Stage::Configured !== $this->stage()) {
			$this->stage = Stage::Created->value;
		}
		$this->hostId = $hostId;
		$this->repository = $repository->sshAddress();
		$this->packages = $packages;
		$this->limits = $limits;
		$this->setupCommand = self::cleanCommand($setupCommand);
		$this->startCommand = self::cleanCommand($startCommand);
		$this->configuredAt = $now;
	}

	/**
	 * Runs the project's turns with another AI provider (or none). The container is marked to
	 * rebuild, since its image holds the program; the stage reached is kept.
	 */
	public function useProvider(?string $providerKey): void
	{
		if ($providerKey !== $this->providerKey) {
			$this->providerKey = $providerKey;
			$this->rebuildNeeded = Stage::Configured !== $this->stage();
		}
	}

	/**
	 * The container no longer matches what the environment should be (its AI provider changed).
	 */
	/**
	 * Its provider's program changed version: the container must be built again to install it,
	 * keeping the stage reached (a configured environment installs it when first built).
	 */
	public function programUpdated(): void
	{
		$this->rebuildNeeded = $this->rebuildNeeded || Stage::Configured !== $this->stage();
	}

	public function rebuildNeeded(): bool
	{
		return $this->rebuildNeeded;
	}

	public function containerCreated(string $deployKey): void
	{
		if (1 !== preg_match('/^ssh-ed25519 [A-Za-z0-9+\/]+=*( \S+)?$/D', trim($deployKey))) {
			throw new \InvalidArgumentException('The deploy key must be an ed25519 public key.');
		}
		$this->deployKey = trim($deployKey);
		if (Stage::Configured === $this->stage()) {
			$this->stage = Stage::Created->value;
		}
		$this->rebuildNeeded = false;
		$this->succeeded();
	}

	/**
	 * @throws StageNotReached
	 */
	public function cloned(): void
	{
		$this->requireAtLeast(Stage::Created);
		if (Stage::Created === $this->stage()) {
			$this->stage = Stage::Cloned->value;
		}
		$this->succeeded();
	}

	/**
	 * @throws StageNotReached
	 */
	public function setUp(): void
	{
		$this->requireAtLeast(Stage::Cloned);
		$this->stage = Stage::Ready->value;
		$this->succeeded();
	}

	/**
	 * @throws EnvironmentBusy
	 */
	public function begin(string $activity, \DateTimeImmutable $now): void
	{
		if ($this->isBusy($now)) {
			throw EnvironmentBusy::with((string) $this->activity);
		}
		$this->activity = $activity;
		$this->activityStartedAt = $now;
		$this->activityHeardAt = $now;
		$this->activityLog = '';
	}

	public function heard(string $output, \DateTimeImmutable $now): void
	{
		$this->activityLog = mb_substr($this->activityLog.$output, -20000);
		$this->activityHeardAt = $now;
	}

	public function end(): void
	{
		$this->activity = null;
	}

	public function isBusy(\DateTimeImmutable $now): bool
	{
		return null !== $this->activity && null !== $this->activityHeardAt && $now < $this->activityHeardAt->modify('+15 minutes');
	}

	/**
	 * Fills the setup and start commands the owner has not set, with what the repository suggests.
	 */
	public function suggestCommands(?string $setupCommand, ?string $startCommand): void
	{
		$this->setupCommand ??= self::cleanCommand($setupCommand);
		$this->startCommand ??= self::cleanCommand($startCommand);
	}

	public function activity(): ?string
	{
		return $this->activity;
	}

	public function activityStartedAt(): ?\DateTimeImmutable
	{
		return $this->activityStartedAt;
	}

	/** When the running step last printed something (or started), to tell the newest output. */
	public function activityHeardAt(): ?\DateTimeImmutable
	{
		return $this->activityHeardAt;
	}

	public function activityLog(): string
	{
		return $this->activityLog;
	}

	public function failed(string $why, \DateTimeImmutable $now): void
	{
		$this->lastFailure = mb_substr(trim($why), -2000);
		$this->lastFailureAt = $now;
	}

	/**
	 * @throws StageNotReached
	 */
	public function requireAtLeast(Stage $needed): void
	{
		$order = array_flip(array_map(static fn (Stage $stage): string => $stage->value, Stage::cases()));
		if ($order[$this->stage] < $order[$needed->value]) {
			throw StageNotReached::needs($needed, $this->stage());
		}
	}

	public function containerName(): string
	{
		return 'barney-'.$this->projectKey;
	}

	public function imageName(): string
	{
		return 'barney-project-'.$this->projectKey;
	}

	/**
	 * @return array{docker: string, work: string, home: string}
	 */
	public function volumes(): array
	{
		return [
			'docker' => 'barney-'.$this->projectKey.'-docker',
			'work' => 'barney-'.$this->projectKey.'-work',
			'home' => 'barney-'.$this->projectKey.'-home',
		];
	}

	/**
	 * Where the clone lives inside the container.
	 */
	public function workingDirectory(): string
	{
		return '/work/'.$this->projectKey;
	}

	public function id(): EnvironmentId
	{
		return $this->id;
	}

	public function projectId(): ProjectId
	{
		return $this->projectId;
	}

	public function projectKey(): string
	{
		return $this->projectKey;
	}

	public function hostId(): string
	{
		return $this->hostId;
	}

	public function providerKey(): ?string
	{
		return $this->providerKey;
	}

	public function repository(): Repository
	{
		return Repository::fromString($this->repository);
	}

	/**
	 * @return list<string>
	 */
	public function packages(): array
	{
		return $this->packages;
	}

	/**
	 * @return list<string>
	 */
	public function limits(): array
	{
		return $this->limits;
	}

	public function setupCommand(): ?string
	{
		return $this->setupCommand;
	}

	public function startCommand(): ?string
	{
		return $this->startCommand;
	}

	public function stage(): Stage
	{
		return Stage::from($this->stage);
	}

	public function deployKey(): ?string
	{
		return $this->deployKey;
	}

	public function lastFailure(): ?string
	{
		return $this->lastFailure;
	}

	public function lastFailureAt(): ?\DateTimeImmutable
	{
		return $this->lastFailureAt;
	}

	private function succeeded(): void
	{
		$this->lastFailure = null;
		$this->lastFailureAt = null;
	}

	/**
	 * @param list<string> $packages
	 *
	 * @return list<string>
	 */
	private static function cleanPackages(array $packages): array
	{
		$clean = [];
		foreach ($packages as $package) {
			$package = trim($package);
			if (1 !== preg_match('/^[a-z0-9][a-z0-9+.-]{1,62}$/D', $package)) {
				throw new \InvalidArgumentException('"'.$package.'" is not a Debian package name.');
			}
			$clean[$package] = $package;
		}
		ksort($clean);

		return array_values($clean);
	}

	/**
	 * @param list<string> $limits
	 *
	 * @return list<string>
	 */
	private static function cleanLimits(array $limits): array
	{
		$clean = [];
		foreach ($limits as $limit) {
			$limit = trim($limit);
			if (1 !== preg_match('/^(core|cpu|data|fsize|locks|memlock|msgqueue|nice|nofile|nproc|rss|rtprio|rttime|sigpending|stack)=(-1|\d{1,19})(:(-1|\d{1,19}))?$/D', $limit, $match)) {
				throw new \InvalidArgumentException('"'.$limit.'" is not a limit like memlock=-1:-1.');
			}
			$clean[$match[1]] = $limit;
		}
		ksort($clean);

		return array_values($clean);
	}

	private static function cleanCommand(?string $command): ?string
	{
		$command = null === $command ? null : trim($command);
		if (null !== $command && mb_strlen($command) > 1000) {
			throw new \InvalidArgumentException('A command is at most 1000 characters.');
		}

		return '' === $command ? null : $command;
	}
}
