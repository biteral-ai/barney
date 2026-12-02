<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\Detection;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Port\StepFollower;
use App\Environments\Domain\Environment\HostKey;
use App\Environments\Domain\Environment\NeededFile;
use App\Environments\Domain\Environment\ProjectSetup;
use App\Environments\Domain\Environment\Service;
use App\Environments\Domain\Environment\SshAddress;

/**
 * A work host that records what it was asked and does nothing.
 */
final class StandInContainers implements ProjectContainers
{
	/** @var list<EnvironmentSpec> */
	public array $created = [];

	/** @var list<string> */
	public array $ran = [];

	public ?string $failure = null;

	/** @var list<ProjectSetup> what the clone offers: a Makefile, unless a test says otherwise */
	public array $setups;

	/** @var list<Service> the services its Compose file publishes */
	public array $services = [];

	/** @var list<string> the containers removed, by name */
	public array $removed = [];

	/** The key a repository's server answers with (a throwaway ED25519 key). */
	public string $serverKey = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIBkzpuDnUOGt2G0VxuLdUUQRHELRDYiSrjXUunrpX0kL';

	/** @var list<string> the servers whose key was read, as `server:port` */
	public array $keysRead = [];

	/** @var list<string> the known_hosts line each clone or fetch trusted */
	public array $cloned = [];

	/** @var list<NeededFile> the files the project may need, as a look at the clone finds them */
	public array $files = [];

	/** @var list<string> the paths of those the clone holds */
	public array $present = [];

	/** @var list<array<string, string>> the private files each step put in the clone, path to contents */
	public array $written = [];

	/** Why the Compose file could not be read, when a test says it cannot. */
	public ?string $composeUnread = null;

	/** How the project's commands end: their exit code and what they print. */
	public int $exitCode = 0;

	public string $printed = 'done';

	/** Called while a command runs, before it is asked whether it goes on. */
	public ?\Closure $during = null;

	/** Whether the start command goes on running (a server in the foreground). */
	public bool $keptRunning = false;

	/** @var list<string> the containers where what the start command left running was ended */
	public array $endedStarts = [];

	/** @var list<string> the programs the image does not hold */
	public array $lacks = [];

	/** @var list<string> the containers where what a step left running was ended */
	public array $ended = [];

	public function __construct()
	{
		$this->setups = [new ProjectSetup('make', 'Makefile', 'make init', 'make start', 'make stop')];
	}

	public function create(EnvironmentSpec $spec, ?StepFollower $follower = null): void
	{
		if (null !== $this->failure) {
			throw new ContainerFailure($this->failure);
		}
		$this->created[] = $spec;
	}

	public function deployKey(EnvironmentSpec $spec): string
	{
		return 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIEYsaxEEO2i4 barney-'.$spec->projectKey;
	}

	public function readHostKey(EnvironmentSpec $spec, SshAddress $server): HostKey
	{
		$this->keysRead[] = $server->host.':'.$server->port;

		return HostKey::fromString($this->serverKey);
	}

	public function cloneOrFetch(EnvironmentSpec $spec, string $knownHosts, ?StepFollower $follower = null): string
	{
		$this->cloned[] = $knownHosts;

		return 'Cloning into '.$spec->workingDirectory;
	}

	public function detect(EnvironmentSpec $spec): Detection
	{
		return new Detection($this->setups, $this->services, $this->files, $this->present, $this->composeUnread);
	}

	public function lacking(EnvironmentSpec $spec, array $programs): array
	{
		return array_values(array_intersect($programs, $this->lacks));
	}

	public function writePrivateFiles(EnvironmentSpec $spec, array $files): void
	{
		$this->written[] = $files;
	}

	public function run(EnvironmentSpec $spec, string $command, int $timeoutSeconds, ?StepFollower $follower = null): CommandRun
	{
		$this->ran[] = $command;
		$follower?->heard($this->printed);
		if (null !== $this->during) {
			($this->during)();
		}
		if (null !== $follower && !$follower->goesOn()) {
			return new CommandRun(143, $this->printed, stopped: true);
		}

		return new CommandRun($this->exitCode, $this->printed);
	}

	public function start(EnvironmentSpec $spec, string $command, int $watchSeconds, ?StepFollower $follower = null): CommandRun
	{
		$this->ran[] = $command;
		$follower?->heard($this->printed);

		return new CommandRun($this->keptRunning ? 0 : $this->exitCode, $this->printed, keptRunning: $this->keptRunning);
	}

	public function endStarted(EnvironmentSpec $spec): void
	{
		$this->endedStarts[] = $spec->containerName;
	}

	public function endLeftover(EnvironmentSpec $spec): void
	{
		$this->ended[] = $spec->containerName;
	}

	public function remove(string $hostId, string $projectKey, string $containerName, string $imageName, array $volumes): void
	{
		if (null !== $this->failure) {
			throw new ContainerFailure($this->failure);
		}
		$this->removed[] = $containerName;
	}
}
