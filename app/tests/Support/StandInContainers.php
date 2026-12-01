<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\Detection;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Domain\Environment\ProjectSetup;
use App\Environments\Domain\Environment\Service;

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

	public function cloneOrFetch(EnvironmentSpec $spec, ?callable $onOutput = null): string
	{
		return 'Cloning into '.$spec->workingDirectory;
	}

	public function detect(EnvironmentSpec $spec): Detection
	{
		return new Detection($this->setups, $this->services);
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
