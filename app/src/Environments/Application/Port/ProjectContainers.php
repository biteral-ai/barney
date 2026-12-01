<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

use App\Environments\Domain\Environment\HostKey;
use App\Environments\Domain\Environment\SshAddress;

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
	 * home volume.
	 *
	 * @throws ContainerFailure
	 */
	public function deployKey(EnvironmentSpec $spec): string;

	/**
	 * The key the repository's server answers with, read from the container (where the clone will
	 * reach it from): ED25519 when it has one, else ECDSA, else RSA. Trusted by nothing until the
	 * owner confirms it.
	 *
	 * @throws ContainerFailure the server does not answer, or answers with no key
	 */
	public function readHostKey(EnvironmentSpec $spec, SshAddress $server): HostKey;

	/**
	 * Clones the repository, or, when it is already there, fetches it and moves the clone forward to
	 * the fetched branch (only when that is a fast-forward: nothing local is ever lost). Over SSH,
	 * trusting the repository's server with that one known_hosts line only.
	 *
	 * @param string                        $knownHosts the line trusting the repository's server
	 * @param (callable(string): void)|null $onOutput   given git's progress as it comes
	 *
	 * @throws ContainerFailure
	 */
	public function cloneOrFetch(EnvironmentSpec $spec, string $knownHosts, ?callable $onOutput = null): string;

	/**
	 * What the clone offers: every way it has to set the project up (a Makefile's, a Taskfile's or
	 * a justfile's targets, a Compose file, a package.json), with the commands each suggests and
	 * the packages those need that the container lacks, and the files the project needs that the
	 * repository does not hold (read by its Compose file, or with a template beside them), with
	 * those the clone holds now. A look that fails finds nothing.
	 */
	public function detect(EnvironmentSpec $spec): Detection;

	/**
	 * Puts the private files in the clone (`$files`, each path to its contents), owned by the
	 * agent, each one inside the clone and kept out of git (the clone's `.git/info/exclude`); a
	 * private file put there before and no longer given is deleted. The contents never reach a
	 * command line.
	 *
	 * @param array<string, string> $files
	 *
	 * @throws ContainerFailure
	 */
	public function writePrivateFiles(EnvironmentSpec $spec, array $files): void;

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
