<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\Detection;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;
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

	public function __construct()
	{
		$this->setups = [new ProjectSetup('make', 'Makefile', 'make init', 'make start', 'make stop')];
	}

	public function create(EnvironmentSpec $spec, ?callable $onOutput = null): void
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

	public function cloneOrFetch(EnvironmentSpec $spec, string $knownHosts, ?callable $onOutput = null): string
	{
		$this->cloned[] = $knownHosts;

		return 'Cloning into '.$spec->workingDirectory;
	}

	public function detect(EnvironmentSpec $spec): Detection
	{
		return new Detection($this->setups, $this->services, $this->files, $this->present);
	}

	public function writePrivateFiles(EnvironmentSpec $spec, array $files): void
	{
		$this->written[] = $files;
	}

	public function run(EnvironmentSpec $spec, string $command, int $timeoutSeconds, ?callable $onOutput = null): CommandRun
	{
		$this->ran[] = $command;

		return new CommandRun(0, 'done');
	}

	public function isRunning(EnvironmentSpec $spec): ?bool
	{
		return [] === $this->created ? null : true;
	}

	public function remove(string $hostId, string $projectKey, string $containerName, string $imageName, array $volumes): void
	{
		$this->removed[] = $containerName;
	}
}
