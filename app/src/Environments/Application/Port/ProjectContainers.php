<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application port: builds and runs a project's container on its work host.
 *
 * Every method is safe to call again: what exists already is kept or brought up to date.
 */
interface ProjectContainers
{
	/**
	 * Builds the project's image, makes its volumes, and (re)creates its container running its
	 * own Docker. Answers once that Docker answers.
	 *
	 * @param (callable(string): void)|null $onOutput given the build's progress as it comes
	 *
	 * @throws ContainerFailure
	 */
	public function create(EnvironmentSpec $spec, ?callable $onOutput = null): void;

	/**
	 * The public half of the container's deploy key, made on first use and kept in the agent's
	 * home volume. Also makes sure the forge's own SSH key is the one it publishes.
	 *
	 * @throws ContainerFailure
	 */
	public function deployKey(EnvironmentSpec $spec): string;

	/**
	 * Clones the repository, or, when it is already there, fetches it and moves the clone forward to
	 * the fetched branch (only when that is a fast-forward: nothing local is ever lost).
	 *
	 * @param (callable(string): void)|null $onOutput given git's progress as it comes
	 *
	 * @throws ContainerFailure
	 */
	public function cloneOrFetch(EnvironmentSpec $spec, ?callable $onOutput = null): string;

	/**
	 * What the repository suggests as its setup and start commands (its Makefile's targets, or its
	 * Compose file), null where it suggests nothing.
	 *
	 * @return array{setup: ?string, start: ?string}
	 */
	public function suggestCommands(EnvironmentSpec $spec): array;

	/**
	 * Runs a shell command in the clone, as the unprivileged `agent` user.
	 *
	 * @param (callable(string): void)|null $onOutput
	 *
	 * @throws ContainerFailure when the container cannot be reached at all
	 */
	public function run(EnvironmentSpec $spec, string $command, int $timeoutSeconds, ?callable $onOutput = null): CommandRun;

	/**
	 * Whether the container is running, null when it does not exist.
	 */
	public function isRunning(EnvironmentSpec $spec): ?bool;

	/**
	 * Removes a removed project's container, image, volumes (the clone, its setup, its own Docker)
	 * and network from its host. What is already gone is passed over.
	 *
	 * @param list<string> $volumes
	 *
	 * @throws ContainerFailure when something there could not be removed
	 */
	public function remove(string $hostId, string $projectKey, string $containerName, string $imageName, array $volumes): void;
}
