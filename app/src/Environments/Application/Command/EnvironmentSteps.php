<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Diagnosis\CommandPrograms;
use App\Environments\Application\Diagnosis\NeedsRootSymptom;
use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\GitHostings;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Port\StepFollower;
use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;
use App\Environments\Domain\Environment\Stage;
use App\Environments\Domain\Environment\StageNotReached;
use App\Environments\Domain\Environment\Step;
use App\Providers\Application\Query\ProviderImageQuery;
use App\Providers\Application\Query\ProviderImageView;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Application\Port\Secrets;

/**
 * Environments, Application: the steps of an environment's life. Each moves the environment on
 * (the next stage, what the clone offers) and throws when it does not work; recording how it
 * went, and saving, is StepRunner's. The private files go into the clone after each clone or
 * fetch and before each command (docs/decisions/2026-12-01-private-files.md), and the clone is
 * looked at after each clone or fetch and before each setup, so what the project needs is current
 * when it is set up.
 */
final readonly class EnvironmentSteps
{
	public const string CREATE = Step::Create->value;
	public const string CLONE = Step::Clone->value;
	public const string SETUP = Step::Setup->value;
	public const string START = Step::Start->value;
	public const string STOP = Step::Stop->value;

	/** Every step, by its name (Domain's Step). */
	public const array ALL = [self::CREATE, self::CLONE, self::SETUP, self::START, self::STOP];

	/** How long the setup command may take, and the start and stop commands, in seconds. */
	private const int SETUP_SECONDS = 3600;
	private const int COMMAND_SECONDS = 600;

	/** How long a start command is watched: ended by then, it brought the services up; still running, it is a server kept running. */
	private const int START_WATCH_SECONDS = 30;

	public function __construct(
		private ProjectContainers $containers,
		private QueryBus $queries,
		private HostRoutes $routes,
		private GitHostings $hostings,
		private Secrets $secrets,
	) {
	}

	/**
	 * Builds the image and (re)creates the container. Answers the deploy key.
	 *
	 * @throws ContainerFailure
	 */
	public function create(Environment $environment, ?StepFollower $follower = null): string
	{
		$provider = $environment->providerKey();
		$spec = EnvironmentSpec::of($environment, null === $provider ? '' : $this->queries->ask(new ProviderImageQuery($provider), ProviderImageView::class)->instructions);
		$follower?->heard("Building the image and starting the container.\n");
		$this->containers->create($spec, $follower);
		$follower?->heard("The container runs, with its own Docker. Making the deploy key.\n");
		$key = $this->containers->deployKey($spec);
		$environment->containerCreated($key);
		// The host's proxy routes the names of every built environment there, this one's anew.
		$this->routes->refresh($environment->hostId());

		return $key;
	}

	/**
	 * Clones the repository or fetches it, then keeps what it offers (look()). On a server that
	 * publishes no key and whose key the owner has not confirmed, it only reads that key, for them
	 * to confirm (TrustHostKeyCommand), and clones nothing. The private files go into the clone
	 * before it is looked at, so the files the project needs are told from those it lacks.
	 *
	 * @throws StageNotReached
	 * @throws ContainerFailure
	 */
	public function clone(Environment $environment, ?StepFollower $follower = null): string
	{
		$environment->requireAtLeast(Stage::Created);
		$spec = EnvironmentSpec::of($environment);
		$repository = $environment->repository();
		// Always over SSH, trusting only the key the hosting publishes or the one the owner confirmed.
		$key = $this->hostings->for($repository->hosting)->publishedKey() ?? $environment->trustedHostKey();
		if (null === $key) {
			$follower?->heard('Reading the key of '.$repository->address->host.".\n");
			$read = $this->containers->readHostKey($spec, $repository->address);
			$environment->hostKeyRead($read);

			return 'The server\'s key is '.$read->fingerprint().". Compare it with the server's own on the project's page; once it is confirmed, the repository is cloned.\n";
		}
		$output = $this->containers->cloneOrFetch($spec, $repository->knownHostsLine($key), $follower);
		$environment->cloned();
		$this->putPrivateFiles($environment, $spec, $follower);
		$this->look($environment, $spec);

		return $output;
	}

	/**
	 * Runs the project's setup, start or stop command. A successful setup makes the environment
	 * ready, and so does a setup with no command (nothing to set up). The start command is started
	 * detached and watched for a while: one that ends brought the services up; one that goes on is
	 * a server in the foreground, left running. Stopping runs the stop command, if any, and ends
	 * what the start command left running.
	 *
	 * @param self::SETUP|self::START|self::STOP $which
	 *
	 * @throws StageNotReached
	 * @throws NoProjectCommand
	 * @throws ContainerFailure
	 * @throws CommandFailed    it did not end well: its exit code, its time limit, or it was stopped
	 */
	public function run(Environment $environment, string $which, ?StepFollower $follower = null): CommandRun
	{
		$setup = self::SETUP === $which;
		$environment->requireAtLeast($setup ? Stage::Cloned : Stage::Ready);
		$spec = EnvironmentSpec::of($environment);
		if ($setup) {
			$this->putPrivateFiles($environment, $spec, $follower);
			$this->look($environment, $spec);
		}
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
		// Without a stop command, stopping ends what the start command left running (a server in the foreground).
		if (null === $shell && (self::START === $which || null === $environment->startCommand())) {
			throw NoProjectCommand::of($environment->projectKey(), $which);
		}
		if (!$setup) {
			$this->putPrivateFiles($environment, $spec, $follower);
		}
		if (null !== $shell) {
			$follower?->heard('$ '.$shell."\n");
			$run = self::START === $which
				? $this->containers->start($spec, $shell, self::START_WATCH_SECONDS, $follower)
				: $this->containers->run($spec, $shell, $setup ? self::SETUP_SECONDS : self::COMMAND_SECONDS, $follower);
			if (!$run->succeeded()) {
				throw CommandFailed::of($which, $run);
			}
		} else {
			$run = new CommandRun(0, '');
		}
		if ($run->keptRunning) {
			$follower?->heard('It keeps running. What it prints goes on in '.ProjectContainers::START_LOG." of the container.\n");
		}
		if (self::STOP === $which) {
			$this->containers->endStarted($spec);
			$follower?->heard("What the start command left running was ended.\n");
		}
		if ($setup) {
			$environment->setUp();
		}

		return $run;
	}

	/**
	 * Ends what a step whose worker went away left running in the environment's container.
	 */
	public function endLeftover(Environment $environment): void
	{
		$this->containers->endLeftover(EnvironmentSpec::of($environment));
	}

	/**
	 * Looks at the clone and keeps what it offers: the ways to set the project up (the first fills
	 * the commands when none was given), the services its Compose file publishes and the files it
	 * needs, and foresees what would stop a step: a program its commands call that the image lacks,
	 * a command that asks to be root. What could not be read is kept as it was known and said, never
	 * taken for "there is none": a Compose file that stopped parsing does not erase the services
	 * the owner chose.
	 *
	 * @throws ContainerFailure the clone could not be looked at at all
	 */
	private function look(Environment $environment, EnvironmentSpec $spec): void
	{
		$detection = $this->containers->detect($spec);
		$environment->detected($detection->setups);
		$foreseen = [];
		if (null === $detection->composeUnread) {
			$environment->servicesFound($detection->services);
			$environment->filesNeeded($detection->files, $detection->present);
		} else {
			$foreseen[] = new Problem(ProblemKind::ComposeUnread, null, $detection->composeUnread);
		}
		// What the commands chosen call that the image does not hold, and whether they ask to be root.
		$commands = [$environment->setupCommand(), $environment->startCommand(), $environment->stopCommand()];
		foreach ($this->containers->lacking($spec, CommandPrograms::of(...$commands)) as $program) {
			$foreseen[] = new Problem(ProblemKind::MissingProgram, $program);
		}
		if (CommandPrograms::wantRoot(...$commands)) {
			$foreseen[] = new Problem(ProblemKind::NeedsRoot, implode(' ', NeedsRootSymptom::packages(implode("\n", array_filter($commands, static fn (?string $command): bool => null !== $command)))));
		}
		$environment->foresee($foreseen);
	}

	/**
	 * Opens the private files and puts them in the clone, saying which (their paths only); those
	 * put there before and no longer kept are deleted.
	 *
	 * @throws ContainerFailure also when one cannot be opened (sealed with another key)
	 */
	private function putPrivateFiles(Environment $environment, EnvironmentSpec $spec, ?StepFollower $follower): void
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
			$follower?->heard('Putting the private files in the clone: '.implode(', ', array_keys($files)).".\n");
		}
		$this->containers->writePrivateFiles($spec, $files);
	}
}
