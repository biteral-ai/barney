<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;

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

	/** @var list<string> the containers removed, by name */
	public array $removed = [];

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

	public function suggestCommands(EnvironmentSpec $spec): array
	{
		return ['setup' => 'make init', 'start' => 'make start'];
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
