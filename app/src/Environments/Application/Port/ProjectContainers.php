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
	/** In the container: what a start command that keeps running prints. */
	public const string START_LOG = '/tmp/barney-start/log';

	/**
	 * Builds the project's image, makes its volumes, and (re)creates its container running its
	 * own Docker. Answers once that Docker answers.
	 *
	 * @param StepFollower|null $follower given the build's progress as it comes
	 *
	 * @throws ContainerFailure also when its follower stopped it
	 */
	public function create(EnvironmentSpec $spec, ?StepFollower $follower = null): void;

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
	 * @param string            $knownHosts the line trusting the repository's server
	 * @param StepFollower|null $follower   given git's progress as it comes
	 *
	 * @throws ContainerFailure also at its time limit, or when its follower stopped it
	 */
	public function cloneOrFetch(EnvironmentSpec $spec, string $knownHosts, ?StepFollower $follower = null): string;

	/**
	 * What the clone offers: every way it has to set the project up (a Makefile's, a Taskfile's or
	 * a justfile's targets, a Compose file, a package.json), with the commands each suggests and
	 * the packages those need that the container lacks, and the files the project needs that the
	 * repository does not hold (read by its Compose file, or with a template beside them), with
	 * those the clone holds now. What could not be read is said (Detection::$unread), never taken
	 * for "there is none".
	 *
	 * @throws ContainerFailure when the clone could not be looked at at all
	 */
	public function detect(EnvironmentSpec $spec): Detection;

	/**
	 * Which of these programs the container does not hold, among those asked about.
	 *
	 * @param list<string> $programs
	 *
	 * @return list<string>
	 *
	 * @throws ContainerFailure when the container could not be asked
	 */
	public function lacking(EnvironmentSpec $spec, array $programs): array;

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
	 * Runs a shell command in the clone, as the unprivileged `agent` user, in a process group of its
	 * own: at its time limit, or when its follower stops it, the whole group is ended in the
	 * container, so nothing it started goes on unwatched.
	 *
	 * @throws ContainerFailure when the container cannot be reached at all
	 */
	public function run(EnvironmentSpec $spec, string $command, int $timeoutSeconds, ?StepFollower $follower = null): CommandRun;

	/**
	 * Starts the project's services with its start command, as the unprivileged `agent` user in the
	 * clone, detached, in a process group of its own. A command that ends (it brought the services
	 * up) answers how; one still running after `$watchSeconds` is a server in the foreground: it is
	 * left running (`keptRunning`), what it prints going on in the container
	 * (`ProjectContainers::START_LOG`). What an earlier start left running is ended first.
	 *
	 * @throws ContainerFailure when the container cannot be reached at all
	 */
	public function start(EnvironmentSpec $spec, string $command, int $watchSeconds, ?StepFollower $follower = null): CommandRun;

	/**
	 * Ends what the start command left running in the container, if anything. Never fails.
	 */
	public function endStarted(EnvironmentSpec $spec): void;

	/**
	 * Ends what the last clone, fetch or command left running in the container, if anything (its
	 * worker went away before it ended). Never fails: what cannot be reached cannot be ended.
	 */
	public function endLeftover(EnvironmentSpec $spec): void;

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
