<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\GitHostings;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\Stage;
use App\Environments\Domain\Environment\StageNotReached;
use App\Providers\Application\Query\ProviderImageQuery;
use App\Providers\Application\Query\ProviderImageView;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Application\Port\Secrets;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: the steps of an environment's life, the same whether the console
 * runs them or the worker does (EnvironmentStepWork). Each step records on the environment what
 * happened: the next stage, or the failure. Saving is the caller's. The private files go into the
 * clone after each clone or fetch and before each command (docs/decisions/2026-12-01-private-files.md).
 */
final readonly class EnvironmentSteps
{
	public const string CREATE = 'create';
	public const string CLONE = 'clone';
	public const string SETUP = 'setup';
	public const string START = 'start';
	public const string STOP = 'stop';

	public function __construct(
		private ProjectContainers $containers,
		private QueryBus $queries,
		private Clock $clock,
		private HostRoutes $routes,
		private GitHostings $hostings,
		private Secrets $secrets,
	) {
	}

	/**
	 * Builds the image and (re)creates the container. Answers the deploy key.
	 *
	 * @param (callable(string): void)|null $onOutput
	 *
	 * @throws ContainerFailure
	 */
	public function create(Environment $environment, ?callable $onOutput = null): string
	{
		$provider = $environment->providerKey();
		$spec = EnvironmentSpec::of($environment, null === $provider ? '' : $this->queries->ask(new ProviderImageQuery($provider), ProviderImageView::class)->instructions);
		try {
			$this->say($onOutput, "Building the image and starting the container.\n");
			$this->containers->create($spec, $onOutput);
			$this->say($onOutput, "The container runs, with its own Docker. Making the deploy key.\n");
			$key = $this->containers->deployKey($spec);
		} catch (ContainerFailure $failure) {
			$environment->failed($failure->getMessage(), $this->clock->now());
			throw $failure;
		}
		$environment->containerCreated($key);
		try {
			// The host's proxy routes the names of every built environment there, this one's anew.
			$this->routes->refresh($environment->hostId());
		} catch (ContainerFailure $failure) {
			$environment->failed($failure->getMessage(), $this->clock->now());
			throw $failure;
		}

		return $key;
	}

	/**
	 * Clones the repository or fetches it, then keeps the ways it offers to set the project up
	 * (the first fills the commands when none was given). On a server that publishes no key and
	 * whose key the owner has not confirmed, it only reads that key, for them to confirm
	 * (TrustHostKeyCommand), and clones nothing. The private files go into the clone before it is
	 * looked at, so the files the project needs are told from those it lacks.
	 *
	 * @param (callable(string): void)|null $onOutput
	 *
	 * @throws StageNotReached
	 * @throws ContainerFailure
	 */
	public function clone(Environment $environment, ?callable $onOutput = null): string
	{
		$environment->requireAtLeast(Stage::Created);
		$spec = EnvironmentSpec::of($environment);
		$repository = $environment->repository();
		// Always over SSH, trusting only the key the hosting publishes or the one the owner confirmed.
		$key = $this->hostings->for($repository->hosting)->publishedKey() ?? $environment->trustedHostKey();
		try {
			if (null === $key) {
				$this->say($onOutput, 'Reading the key of '.$repository->address->host.".\n");
				$read = $this->containers->readHostKey($spec, $repository->address);
				$environment->hostKeyRead($read);

				return 'The server\'s key is '.$read->fingerprint().". Compare it with the server's own on the project's page; once it is confirmed, the repository is cloned.\n";
			}
			$output = $this->containers->cloneOrFetch($spec, $repository->knownHostsLine($key), $onOutput);
			$this->putPrivateFiles($environment, $spec, $onOutput);
			$detection = $this->containers->detect($spec);
		} catch (ContainerFailure $failure) {
			$environment->failed($failure->getMessage(), $this->clock->now());
			throw $failure;
		}
		$environment->cloned();
		$environment->detected($detection->setups);
		$environment->servicesFound($detection->services);
		$environment->filesNeeded($detection->files, $detection->present);

		return $output;
	}

	/**
	 * Runs the project's setup, start or stop command. A successful setup makes the environment
	 * ready, and so does a setup with no command (nothing to set up).
	 *
	 * @param self::SETUP|self::START|self::STOP $which
	 * @param (callable(string): void)|null      $onOutput
	 *
	 * @throws StageNotReached
	 * @throws NoProjectCommand
	 * @throws ContainerFailure
	 */
	public function run(Environment $environment, string $which, ?callable $onOutput = null): CommandRun
	{
		$setup = self::SETUP === $which;
		$environment->requireAtLeast($setup ? Stage::Cloned : Stage::Ready);
		$shell = match ($which) {
			self::SETUP => $environment->setupCommand(),
			self::START => $environment->startCommand(),
			default => $environment->stopCommand(),
		};
		if (null === $shell && $setup) {
			// Nothing to set up (an empty repository, a project that needs nothing): it is ready.
			$environment->setUp();

			return new CommandRun(0, "Nothing to set up.\n");
		}
		if (null === $shell) {
			throw NoProjectCommand::of($environment->projectKey(), $which);
		}
		$spec = EnvironmentSpec::of($environment);
		try {
			$this->putPrivateFiles($environment, $spec, $onOutput);
		} catch (ContainerFailure $failure) {
			$environment->failed($failure->getMessage(), $this->clock->now());
			throw $failure;
		}
		$run = $this->containers->run($spec, $shell, $setup ? 3600 : 600, $onOutput);
		if ($run->succeeded()) {
			if ($setup) {
				$environment->setUp();
			}
		} else {
			$environment->failed('The '.$which.' command ended with code '.$run->exitCode.': '.mb_substr($run->output, -1500), $this->clock->now());
		}

		return $run;
	}

	/**
	 * Opens the private files and puts them in the clone, saying which (their paths only); those
	 * put there before and no longer kept are deleted.
	 *
	 * @param (callable(string): void)|null $onOutput
	 *
	 * @throws ContainerFailure also when one cannot be opened (sealed with another key)
	 */
	private function putPrivateFiles(Environment $environment, EnvironmentSpec $spec, ?callable $onOutput): void
	{
		$files = [];
		foreach ($environment->privateFiles() as $file) {
			try {
				$files[$file->path] = $this->secrets->decrypt($file->sealed);
			} catch (\RuntimeException) {
				throw new ContainerFailure('The private file '.$file->path.' could not be opened; save it again.');
			}
		}
		if ([] !== $files) {
			$this->say($onOutput, 'Putting the private files in the clone: '.implode(', ', array_keys($files)).".\n");
		}
		$this->containers->writePrivateFiles($spec, $files);
	}

	/**
	 * @param (callable(string): void)|null $onOutput
	 */
	private function say(?callable $onOutput, string $text): void
	{
		if (null !== $onOutput) {
			$onOutput($text);
		}
	}
}
