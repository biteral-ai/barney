<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\Stage;
use App\Environments\Domain\Environment\StageNotReached;
use App\Providers\Application\Query\ProviderImageQuery;
use App\Providers\Application\Query\ProviderImageView;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: the steps of an environment's life, the same whether the console
 * runs them or the worker does (EnvironmentStepWork). Each step records on the environment what
 * happened: the next stage, or the failure. Saving is the caller's.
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
	 * (the first fills the commands when none was given).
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
		try {
			$output = $this->containers->cloneOrFetch($spec, $onOutput);
			$detection = $this->containers->detect($spec);
		} catch (ContainerFailure $failure) {
			$environment->failed($failure->getMessage(), $this->clock->now());
			throw $failure;
		}
		$environment->cloned();
		$environment->detected($detection->setups);
		$environment->servicesFound($detection->services);

		return $output;
	}

	/**
	 * Runs the project's setup, start or stop command. A successful setup makes the environment
	 * ready.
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
		if (null === $shell) {
			throw NoProjectCommand::of($environment->projectKey(), $which);
		}
		$run = $this->containers->run(EnvironmentSpec::of($environment), $shell, $setup ? 3600 : 600, $onOutput);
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
	 * @param (callable(string): void)|null $onOutput
	 */
	private function say(?callable $onOutput, string $text): void
	{
		if (null !== $onOutput) {
			$onOutput($text);
		}
	}
}
