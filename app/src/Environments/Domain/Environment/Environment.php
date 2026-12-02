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
 * - one environment per project, for the project's whole life, and none for a project whose key
 *   is one of RESERVED_KEYS (the names of Barney's own containers on a work host);
 * - packages are Debian package names and limits are `name=soft:hard`, `memory=<n>k|m|g` or
 *   `cpus=<n>`, so neither can carry anything else into the image or the container's settings;
 * - stages are reached in order; changing the host, packages or limits takes it back to Configured
 *   (the container must be recreated), keeping the clone;
 * - changing the AI provider keeps the stage reached: the clone, its setup and its inner Docker
 *   live on volumes the new container keeps, only the image changes; the container is marked to
 *   rebuild until it has been created again, which never takes the stage back; so does adding
 *   packages to its image;
 * - services found in the Compose file are found again at each clone, keeping what the owner chose
 *   for them; those the owner added stay; a host port and a name (over HTTPS or plain HTTP) belong
 *   to one service of one environment on a work host; changing how services are reached marks the
 *   container to rebuild, keeping the stage reached;
 * - the setup, start and stop commands come from one of the ways the repository offers (its
 *   setups, found at each clone or fetch) or are the owner's own (`custom`); the first way found
 *   fills them when none was given, and a way no longer found leaves them as the owner's own;
 * - the repository is always cloned over SSH; a server that publishes no key (the owner's own) is
 *   trusted only with the key read from it whose fingerprint the owner confirmed, and only while
 *   the repository is on that server (docs/decisions/2026-12-01-repository-hostings.md);
 * - private files (docs/decisions/2026-12-01-private-files.md) are at most MAX_PRIVATE_FILES,
 *   one per path, held sealed; the files the project needs are found again at each clone or fetch:
 *   those it lacks, and those Barney keeps for it;
 * - the last failure is kept, with the step it happened in and the causes found for it (its
 *   Problems), until a step at least as far along goes well (a fetch that works does not hide a
 *   setup that failed; a start that works clears a stop that failed); what the last look at the clone says would stop
 *   a step (`foreseen`: a Compose file that cannot be read, a program its commands lack) is kept
 *   until the next look;
 * - one piece of work at a time: a step cannot start, and the description cannot change, while
 *   another step is asked for or runs. A step is asked for (queued, with an id of its own), then
 *   taken by a worker, which says it is alive every few seconds; only what carries the step's id
 *   can report on it or end it, so a message given twice by the queue never runs it twice. A
 *   step whose worker stopped saying it is alive for STALE_SECONDS is ended as failed (`expire`);
 *   one only asked for never expires and can be cancelled (`askToStop`). Its output is kept, the
 *   last 20 000 characters;
 * - the image is out of date (`imageOutdated`) when its AI provider or that provider's program
 *   changed since it was built: no turn runs on it until it is rebuilt. A change in how services
 *   are reached also waits for a rebuild (`rebuildNeeded`), without stopping turns.
 */
class Environment
{
	/** The commands are the owner's own, not a way the repository offers. */
	public const string CUSTOM = 'custom';

	/** The most private files one environment keeps. */
	public const int MAX_PRIVATE_FILES = 20;

	/**
	 * Project keys no environment is made for: `barney-<key>` would be the name of a container
	 * Barney runs for itself on a work host (the host's proxy, and Barney's own services where it
	 * shares the machine: compose.yaml), which the environment's build would remove and replace.
	 */
	public const array RESERVED_KEYS = ['proxy', 'app', 'worker', 'worker-steps', 'worker-quick', 'sampler', 'storage', 'storage-init'];

	/** How long a running step may go without its worker saying it is alive. */
	public const int STALE_SECONDS = 300;

	private string $repository;

	private string $repositoryHosting;

	/**
	 * The key of the repository's server, for a hosting that publishes none (a server of the
	 * owner's own): read in the clone step, trusted once the owner confirms its fingerprint, and
	 * only for the server it was read from.
	 *
	 * @var array{server: string, key: string, trusted: bool}|null
	 */
	private ?array $hostKey = null;

	private string $stage;

	private ?string $deployKey = null;

	private ?string $lastFailure = null;

	private ?\DateTimeImmutable $lastFailureAt = null;

	/** The step the last failure happened in. */
	private ?string $lastFailureStep = null;

	/** @var list<array<mixed>> why the last failure happened, as Problem::toArray() */
	private array $lastProblems = [];

	/** @var list<array<mixed>> what the last look at the clone says would stop a step, as Problem::toArray() */
	private array $foreseen = [];

	private ?string $activity = null;

	/** What tells this asking of the step from any other: only its bearer reports on it. */
	private ?string $activityId = null;

	/** When the step was asked for; it waits for a worker until `activityStartedAt`. */
	private ?\DateTimeImmutable $activityAskedAt = null;

	private ?\DateTimeImmutable $activityStartedAt = null;

	/** The owner asked the running step to stop; its worker ends it. */
	private bool $stopAsked = false;

	/** The image no longer holds what its turns need: another provider, or its program updated. */
	private bool $imageOutdated = false;

	private ?\DateTimeImmutable $activityHeardAt = null;

	private string $activityLog = '';

	private bool $rebuildNeeded = false;

	private ?string $stopCommand = null;

	/** Where the commands come from: a setup's kind, `custom`, or null before the first clone. */
	private ?string $commandsFrom = null;

	/** @var list<array<mixed>> the ways the repository offers, as ProjectSetup::toArray() */
	private array $setups = [];

	/** @var list<array<mixed>> the services that can be reached from outside, as Service::toArray() */
	private array $services = [];

	/** @var list<array<mixed>> the files kept for the clone that are not in the repository, as PrivateFile::toArray() */
	private array $privateFiles = [];

	/** @var list<array<mixed>> the files the project needs that its clone lacks, as NeededFile::toArray() */
	private array $neededFiles = [];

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
		$this->repositoryHosting = $repository->hosting->value;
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
		if (\in_array($projectKey, self::RESERVED_KEYS, true)) {
			throw new \InvalidArgumentException('A project called "'.$projectKey.'" cannot have an environment: Barney keeps that name for itself on a work host. Give the project another name.');
		}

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
		$this->mustBeFree();
		$packages = self::cleanPackages($packages);
		$limits = self::cleanLimits($limits);
		if ($hostId !== $this->hostId || $packages !== $this->packages || $limits !== $this->limits) {
			$this->stage = Stage::Configured->value;
			$this->rebuildNeeded = false;
			$this->imageOutdated = false;
		}
		$this->useProvider($providerKey);
		if (!$repository->equals($this->repository()) && Stage::Configured !== $this->stage()) {
			$this->stage = Stage::Created->value;
		}
		$this->hostId = $hostId;
		$this->repository = $repository->sshAddress();
		$this->repositoryHosting = $repository->hosting->value;
		$this->packages = $packages;
		$this->limits = $limits;
		// Commands not given are left as they were chosen (from the page, or found in the clone);
		// given, they are the owner's own, and the stop command chosen with the others stays.
		$setupCommand = self::cleanCommand($setupCommand);
		$startCommand = self::cleanCommand($startCommand);
		if (null !== $setupCommand || null !== $startCommand) {
			if ($setupCommand !== $this->setupCommand || $startCommand !== $this->startCommand) {
				$this->commandsFrom = self::CUSTOM;
			}
			$this->setupCommand = $setupCommand;
			$this->startCommand = $startCommand;
		}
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
			$this->imageOutdated = $this->rebuildNeeded;
		}
	}

	/**
	 * Its provider's program changed version: the container must be built again to install it,
	 * keeping the stage reached (a configured environment installs it when first built).
	 */
	public function programUpdated(): void
	{
		$built = Stage::Configured !== $this->stage();
		$this->rebuildNeeded = $this->rebuildNeeded || $built;
		$this->imageOutdated = $this->imageOutdated || $built;
	}

	/**
	 * Whether the container waits to be built again, for any reason.
	 */
	public function rebuildNeeded(): bool
	{
		return $this->rebuildNeeded;
	}

	/**
	 * Whether the image lacks what a turn needs (another provider, its program updated): no turn
	 * runs until it is rebuilt.
	 */
	public function imageOutdated(): bool
	{
		return $this->imageOutdated;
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
		$this->imageOutdated = false;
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
	}

	/**
	 * The key read from the repository's server, for the owner to confirm. The one already trusted
	 * for that server is kept as it is.
	 */
	public function hostKeyRead(HostKey $key): void
	{
		$server = $this->repository()->address->knownHostsName();
		if (null === $this->trustedHostKey() || (string) $this->trustedHostKey() !== (string) $key) {
			$this->hostKey = ['server' => $server, 'key' => (string) $key, 'trusted' => false];
		}
	}

	/**
	 * Trusts the key read from the repository's server, the one whose fingerprint the owner saw.
	 *
	 * @throws HostKeyNotConfirmed
	 */
	public function trustHostKey(string $fingerprint): void
	{
		$offered = $this->offeredHostKey() ?? throw HostKeyNotConfirmed::notRead();
		if (!hash_equals($offered->fingerprint(), $fingerprint)) {
			throw HostKeyNotConfirmed::changed();
		}
		$this->hostKey = ['server' => $this->repository()->address->knownHostsName(), 'key' => (string) $offered, 'trusted' => true];
	}

	/**
	 * The key the owner confirmed for the repository's server, if it is still that server.
	 */
	public function trustedHostKey(): ?HostKey
	{
		return $this->hostKey(true);
	}

	/**
	 * The key read from the repository's server, waiting for the owner's word.
	 */
	public function offeredHostKey(): ?HostKey
	{
		return $this->hostKey(false);
	}

	/**
	 * @throws StageNotReached
	 */
	public function setUp(): void
	{
		$this->requireAtLeast(Stage::Cloned);
		$this->stage = Stage::Ready->value;
	}

	/**
	 * Asks for a step: it waits for a worker under `$id`, which whoever does it must carry.
	 *
	 * @throws EnvironmentBusy           while another step is asked for or runs
	 * @throws \InvalidArgumentException a step that is not one (Step), or an id that is not one
	 */
	public function begin(string $activity, string $id, \DateTimeImmutable $now): void
	{
		$this->mustBeFree();
		if (null === Step::tryFrom($activity)) {
			throw new \InvalidArgumentException('Unknown step "'.$activity.'".');
		}
		if (1 !== preg_match('/^[a-z0-9-]{8,64}$/D', $id)) {
			throw new \InvalidArgumentException('A step\'s id is 8 to 64 lowercase letters, digits and dashes.');
		}
		$this->activity = $activity;
		$this->activityId = $id;
		$this->activityAskedAt = $now;
		$this->activityStartedAt = null;
		$this->activityHeardAt = null;
		$this->activityLog = '';
		$this->stopAsked = false;
	}

	/**
	 * Whether `$id` is the step asked for or running now.
	 */
	public function isStep(string $id): bool
	{
		return null !== $this->activity && null !== $this->activityId && hash_equals($this->activityId, $id);
	}

	/**
	 * Whether a worker took the step (it runs), or it still waits for one.
	 */
	public function isTaken(): bool
	{
		return null !== $this->activity && null !== $this->activityStartedAt;
	}

	/**
	 * A worker takes the step `$id`. False, and nothing changes, when it is not the step asked for
	 * or was taken before (the queue gave its message twice).
	 */
	public function take(string $id, \DateTimeImmutable $now): bool
	{
		if (!$this->isStep($id) || $this->isTaken()) {
			return false;
		}
		$this->activityStartedAt = $now;
		$this->activityHeardAt = $now;

		return true;
	}

	/**
	 * What the step `$id` printed; its worker is alive.
	 */
	public function heard(string $id, string $output, \DateTimeImmutable $now): void
	{
		if ($this->isStep($id)) {
			$this->activityLog = mb_substr($this->activityLog.$output, -20000);
			$this->activityHeardAt = $now;
		}
	}

	/**
	 * The worker doing the step `$id` is alive, whether or not the step prints anything.
	 */
	public function alive(string $id, \DateTimeImmutable $now): void
	{
		if ($this->isStep($id) && $this->isTaken()) {
			$this->activityHeardAt = $now;
		}
	}

	/**
	 * The step `$id` ended: with `$failure` kept as the last failure and `$problems` as its causes,
	 * or well, which clears the last failure of a step no further along than this one. False when it is not the step asked for or running (it was ended
	 * some other way).
	 *
	 * @param list<Problem> $problems
	 */
	public function finish(string $id, ?string $failure, array $problems, \DateTimeImmutable $now): bool
	{
		if (!$this->isStep($id)) {
			return false;
		}
		if (null === $failure) {
			$failed = Step::tryFrom((string) $this->lastFailureStep);
			if (null === $failed || $failed->rank() <= (Step::tryFrom((string) $this->activity)?->rank() ?? 0)) {
				$this->lastFailure = null;
				$this->lastFailureAt = null;
				$this->lastFailureStep = null;
				$this->lastProblems = [];
			}
		} else {
			$this->failed($failure, $problems, (string) $this->activity, $now);
		}
		$this->free();

		return true;
	}

	/**
	 * The owner stops the step. One still waiting for a worker is cancelled at once (true: there is
	 * nothing left to stop); a running one is marked for its worker to end (false).
	 *
	 * @throws \InvalidArgumentException no step is asked for or runs
	 */
	public function askToStop(): bool
	{
		if (null === $this->activity) {
			throw new \InvalidArgumentException('No step is running.');
		}
		if (!$this->isTaken()) {
			$this->free();

			return true;
		}
		$this->stopAsked = true;

		return false;
	}

	public function stopAsked(): bool
	{
		return $this->stopAsked;
	}

	/**
	 * Ends as failed a running step whose worker has not said it is alive for STALE_SECONDS (it
	 * was stopped or died). True when it did.
	 */
	public function expire(\DateTimeImmutable $now): bool
	{
		if (!$this->isTaken() || null === $this->activityHeardAt || $now->getTimestamp() - $this->activityHeardAt->getTimestamp() < self::STALE_SECONDS) {
			return false;
		}
		$this->failed('The worker doing this step stopped before it ended. Start it again.', [new Problem(ProblemKind::WorkerGone)], (string) $this->activity, $now);
		$this->free();

		return true;
	}

	/**
	 * Whether a step is asked for or runs.
	 */
	public function isBusy(): bool
	{
		return null !== $this->activity;
	}

	/**
	 * Keeps the ways the repository offers, as found at a clone or a fetch. The first with something
	 * to run fills the commands when none was given; commands given before (the console's) are the owner's own; a
	 * way the commands came from that is no longer found leaves them as the owner's own.
	 *
	 * @param list<ProjectSetup> $setups in the order the project's own way wins
	 */
	public function detected(array $setups): void
	{
		$this->setups = array_map(static fn (ProjectSetup $setup): array => $setup->toArray(), $setups);
		if (null === $this->commandsFrom) {
			if (null !== $this->setupCommand || null !== $this->startCommand) {
				$this->commandsFrom = self::CUSTOM;
			} else {
				foreach ($setups as $setup) {
					if (null !== $setup->setup || null !== $setup->start) {
						$this->commandsFrom = $setup->kind;
						$this->setupCommand = $setup->setup;
						$this->startCommand = $setup->start;
						$this->stopCommand = $setup->stop;
						break;
					}
				}
			}
		} elseif (self::CUSTOM !== $this->commandsFrom && null === $this->offered($this->commandsFrom)) {
			$this->commandsFrom = self::CUSTOM;
		}
	}

	/**
	 * The commands, taken from one of the ways found (`$from`, a kind) or the owner's own
	 * (`custom`), as the owner left them.
	 *
	 * @throws \InvalidArgumentException a way the repository does not offer, or a command too long
	 * @throws EnvironmentBusy           while a step runs
	 */
	public function chooseCommands(string $from, ?string $setupCommand, ?string $startCommand, ?string $stopCommand): void
	{
		$this->mustBeFree();
		if (self::CUSTOM !== $from && null === $this->offered($from)) {
			throw new \InvalidArgumentException('The repository offers no such way to set it up.');
		}
		$this->commandsFrom = $from;
		$this->setupCommand = self::cleanCommand($setupCommand);
		$this->startCommand = self::cleanCommand($startCommand);
		$this->stopCommand = self::cleanCommand($stopCommand);
	}

	/**
	 * Adds Debian packages to the image (what a command lacked, or wanted to install as root). The
	 * container is marked to rebuild, keeping the stage reached: the clone and the inner Docker are
	 * on volumes the new container keeps.
	 *
	 * @param list<string> $packages
	 *
	 * @throws \InvalidArgumentException nothing to add, or a name that is not a package's
	 */
	public function addPackages(array $packages): void
	{
		$wanted = self::cleanPackages([...$this->packages, ...$packages]);
		if ($wanted === $this->packages) {
			throw new \InvalidArgumentException('The environment has these packages already.');
		}
		$this->packages = $wanted;
		$this->rebuildNeeded = Stage::Configured !== $this->stage();
	}

	/**
	 * The Compose file's services as found at a clone or a fetch, each keeping what the owner chose
	 * for it before; those no longer found go, those the owner added stay.
	 *
	 * @param list<Service> $found
	 */
	public function servicesFound(array $found): void
	{
		$before = [];
		foreach ($this->services() as $service) {
			$before[$service->key()] = $service;
		}
		$services = [];
		foreach ($found as $service) {
			$kept = $before[$service->key()] ?? null;
			$services[$service->key()] = null === $kept || $service->local
				? new Service($service->name, $service->port, found: true, local: $service->local)
				: new Service($service->name, $service->port, $kept->names, $kept->secure, $kept->exposed, true, false, $kept->hostPort);
		}
		foreach ($before as $key => $service) {
			if (!$service->found && !isset($services[$key])) {
				$services[$key] = $service;
			}
		}
		$this->keepServices(array_values($services));
	}

	/**
	 * The owner's choices for the services (by key: exposed or not, names, HTTPS or not), one
	 * added and those added before taken away. A service exposed without names gets the first host
	 * port free on its work host; a name is refused when another service on the work host answers
	 * to it the same way. A change in how they are reached marks the container to rebuild.
	 *
	 * @param array<string, array{exposed: bool, names: list<string>, secure: bool}> $choices
	 * @param list<string>                                                           $removed    keys of services the owner added
	 * @param list<int>                                                              $takenPorts host ports other environments on the work host use
	 * @param list<string>                                                           $takenNames names other environments on the work host use, as Service::routes()
	 *
	 * @throws \InvalidArgumentException a service twice, a name or port taken, no port left
	 * @throws EnvironmentBusy           while a step runs
	 */
	public function chooseServices(array $choices, ?Service $added, array $removed, array $takenPorts, array $takenNames): void
	{
		$this->mustBeFree();
		$services = [];
		foreach ($this->services() as $service) {
			if (!$service->found && \in_array($service->key(), $removed, true)) {
				continue;
			}
			$choice = $choices[$service->key()] ?? null;
			$services[$service->key()] = null === $choice ? $service : $service->chosen($choice['exposed'], $choice['names'], $choice['secure']);
		}
		if (null !== $added) {
			if (isset($services[$added->key()])) {
				throw new \InvalidArgumentException('There is already a service "'.$added->name.'" on port '.$added->port.'.');
			}
			$services[$added->key()] = $added;
		}

		$routes = $takenNames;
		foreach ($services as $service) {
			foreach ($service->exposed ? $service->routes() : [] as $route) {
				if (\in_array($route, $routes, true)) {
					throw new \InvalidArgumentException('Another service on this host answers to '.substr($route, (int) strpos($route, ' ') + 1).' already.');
				}
				$routes[] = $route;
			}
		}
		$ports = $takenPorts;
		foreach ($services as $service) {
			if ($service->byPort() && null !== $service->hostPort) {
				$ports[] = $service->hostPort;
			}
		}
		foreach ($services as $key => $service) {
			if ($service->byPort() && (null === $service->hostPort || \in_array($service->hostPort, $takenPorts, true))) {
				$free = self::freePort($ports);
				$ports[] = $free;
				$services[$key] = $service->onHostPort($free);
			}
		}
		$this->keepServices(array_values($services));
	}

	/**
	 * Keeps the files the project needs, from those found at a clone or a fetch (`$found`, after
	 * the private files were put in the clone): one the clone lacks (not in `$present`), or one
	 * Barney keeps for it. A file the project makes for itself (present, not Barney's) is not needed.
	 *
	 * @param list<NeededFile> $found
	 * @param list<string>     $present the paths found that the clone holds
	 */
	public function filesNeeded(array $found, array $present): void
	{
		$needed = [];
		foreach ($found as $file) {
			if (!\in_array($file->path, $present, true) || null !== $this->privateFile($file->path)) {
				$needed[$file->path] = isset($needed[$file->path]) ? $needed[$file->path]->with($file) : $file;
			}
		}
		$this->neededFiles = array_values(array_map(static fn (NeededFile $file): array => $file->toArray(), $needed));
	}

	/**
	 * Keeps a private file (sealed), replacing the one kept at the same path. It goes into the
	 * clone at the next step.
	 *
	 * @throws \InvalidArgumentException a path that is not one, or one file too many
	 * @throws EnvironmentBusy           while a step runs
	 */
	public function keepPrivateFile(string $path, string $sealed, \DateTimeImmutable $now): void
	{
		$this->mustBeFree();
		$file = new PrivateFile($path, $sealed, $now);
		$files = [];
		foreach ($this->privateFiles() as $kept) {
			if ($kept->path !== $file->path) {
				$files[] = $kept;
			}
		}
		if (\count($files) >= self::MAX_PRIVATE_FILES) {
			throw new \InvalidArgumentException('A project keeps at most '.self::MAX_PRIVATE_FILES.' private files.');
		}
		$files[] = $file;
		usort($files, static fn (PrivateFile $a, PrivateFile $b): int => strcmp($a->path, $b->path));
		$this->privateFiles = array_map(static fn (PrivateFile $kept): array => $kept->toArray(), $files);
	}

	/**
	 * Stops keeping a private file; the copy in the clone is deleted at the next step.
	 *
	 * @throws \InvalidArgumentException no such private file
	 * @throws EnvironmentBusy           while a step runs
	 */
	public function forgetPrivateFile(string $path): void
	{
		$this->mustBeFree();
		if (null === $this->privateFile($path)) {
			throw new \InvalidArgumentException('The project keeps no such private file.');
		}
		$this->privateFiles = array_values(array_map(
			static fn (PrivateFile $kept): array => $kept->toArray(),
			array_filter($this->privateFiles(), static fn (PrivateFile $kept): bool => $kept->path !== $path),
		));
	}

	/**
	 * @return list<PrivateFile>
	 */
	public function privateFiles(): array
	{
		return array_map(static fn (array $stored): PrivateFile => PrivateFile::fromArray($stored), $this->privateFiles);
	}

	public function privateFile(string $path): ?PrivateFile
	{
		foreach ($this->privateFiles() as $kept) {
			if ($kept->path === $path) {
				return $kept;
			}
		}

		return null;
	}

	/**
	 * @return list<NeededFile>
	 */
	public function neededFiles(): array
	{
		return array_map(static fn (array $stored): NeededFile => NeededFile::fromArray($stored), $this->neededFiles);
	}

	/**
	 * The files the project cannot run without that Barney does not keep for it.
	 *
	 * @return list<NeededFile>
	 */
	public function missingFiles(): array
	{
		return array_values(array_filter($this->neededFiles(), fn (NeededFile $file): bool => $file->required() && null === $this->privateFile($file->path)));
	}

	/**
	 * @return list<Service>
	 */
	public function services(): array
	{
		return array_map(static fn (array $stored): Service => Service::fromArray($stored), $this->services);
	}

	/**
	 * @return list<ProjectSetup>
	 */
	public function setups(): array
	{
		return array_map(static fn (array $stored): ProjectSetup => ProjectSetup::fromArray($stored), $this->setups);
	}

	public function commandsFrom(): ?string
	{
		return $this->commandsFrom;
	}

	public function stopCommand(): ?string
	{
		return $this->stopCommand;
	}

	/**
	 * Keeps the services; when how they are reached changed, the container is marked to rebuild.
	 *
	 * @param list<Service> $services
	 */
	private function keepServices(array $services): void
	{
		if (self::reached($services) !== self::reached($this->services())) {
			$this->rebuildNeeded = $this->rebuildNeeded || Stage::Configured !== $this->stage();
		}
		$this->services = array_map(static fn (Service $service): array => $service->toArray(), $services);
	}

	/**
	 * How the exposed services are reached, to tell whether that changed.
	 *
	 * @param list<Service> $services
	 *
	 * @return list<array{string, list<string>, bool, ?int}>
	 */
	private static function reached(array $services): array
	{
		$reached = [];
		foreach ($services as $service) {
			if ($service->exposed) {
				$reached[] = [$service->key(), $service->names, $service->secure, $service->hostPort];
			}
		}

		return $reached;
	}

	/**
	 * @param list<int> $taken
	 *
	 * @throws \InvalidArgumentException none is left
	 */
	private static function freePort(array $taken): int
	{
		for ($port = Service::FIRST_PORT; $port <= Service::LAST_PORT; ++$port) {
			if (!\in_array($port, $taken, true)) {
				return $port;
			}
		}

		throw new \InvalidArgumentException('Every port of the work host Barney publishes on is taken.');
	}

	private function offered(string $kind): ?ProjectSetup
	{
		foreach ($this->setups() as $setup) {
			if ($kind === $setup->kind) {
				return $setup;
			}
		}

		return null;
	}

	public function activity(): ?string
	{
		return $this->activity;
	}

	public function activityId(): ?string
	{
		return $this->activityId;
	}

	public function activityAskedAt(): ?\DateTimeImmutable
	{
		return $this->activityAskedAt;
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

	/**
	 * The step the last failure happened in.
	 */
	public function lastFailureStep(): ?string
	{
		return $this->lastFailureStep;
	}

	/**
	 * Why the last failure happened: the causes found for it, none when it is not known.
	 *
	 * @return list<Problem>
	 */
	public function lastProblems(): array
	{
		return array_map(static fn (array $stored): Problem => Problem::fromArray($stored), $this->lastProblems);
	}

	/**
	 * Keeps what a look at the clone says would stop a step, in place of what the look before said.
	 *
	 * @param list<Problem> $problems
	 */
	public function foresee(array $problems): void
	{
		$kept = [];
		foreach ($problems as $problem) {
			$kept[$problem->key()] = $problem->toArray();
		}
		$this->foreseen = array_values($kept);
	}

	/**
	 * @return list<Problem>
	 */
	public function foreseen(): array
	{
		return array_map(static fn (array $stored): Problem => Problem::fromArray($stored), $this->foreseen);
	}

	/**
	 * @param list<Problem> $problems
	 */
	private function failed(string $why, array $problems, string $step, \DateTimeImmutable $now): void
	{
		$this->lastFailure = mb_substr(trim($why), -2000);
		$this->lastFailureAt = $now;
		$this->lastFailureStep = $step;
		$this->lastProblems = array_map(static fn (Problem $problem): array => $problem->toArray(), $problems);
	}

	private function free(): void
	{
		$this->activity = null;
		$this->activityId = null;
		$this->stopAsked = false;
	}

	/**
	 * @throws EnvironmentBusy while a step is asked for or runs
	 */
	private function mustBeFree(): void
	{
		if (null !== $this->activity) {
			throw EnvironmentBusy::with($this->activity);
		}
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
		return Repository::stored($this->repositoryHosting, $this->repository);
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

	private function hostKey(bool $trusted): ?HostKey
	{
		if (null === $this->hostKey || $trusted !== $this->hostKey['trusted'] || $this->hostKey['server'] !== $this->repository()->address->knownHostsName()) {
			return null;
		}

		return HostKey::fromString($this->hostKey['key']);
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
			// A ulimit (`name=soft:hard`), or what the whole container may use: memory (`memory=8g`) and
			// processors (`cpus=4`, `cpus=1.5`).
			if (1 !== preg_match('/^(core|cpu|data|fsize|locks|memlock|msgqueue|nice|nofile|nproc|rss|rtprio|rttime|sigpending|stack)=(-1|\d{1,19})(:(-1|\d{1,19}))?$/D', $limit, $match)
				&& 1 !== preg_match('/^(memory)=[1-9]\d{0,9}[kmg]$/D', $limit, $match)
				&& 1 !== preg_match('/^(cpus)=\d{1,3}(\.\d{1,2})?$/D', $limit, $match)) {
				throw new \InvalidArgumentException('"'.$limit.'" is not a limit like memlock=-1:-1, memory=8g or cpus=4.');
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
