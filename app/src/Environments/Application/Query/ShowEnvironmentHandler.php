<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Environments\Application\Command\EnvironmentNotConfigured;
use App\Environments\Application\Command\EnvironmentStep;
use App\Environments\Application\Diagnosis\CommandPrograms;
use App\Environments\Application\Diagnosis\ProgramPackages;
use App\Environments\Application\Port\FiguresStore;
use App\Environments\Application\Port\GitHostings;
use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\NeededFile;
use App\Environments\Domain\Environment\PrivateFile;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;
use App\Environments\Domain\Environment\ProjectSetup;
use App\Environments\Domain\Environment\Service;
use App\Hosts\Application\Query\FindHostQuery;
use App\Hosts\Application\Query\HostView;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles ShowEnvironmentQuery.
 */
#[AsQueryHandler]
final readonly class ShowEnvironmentHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private FiguresStore $figures,
		private Clock $clock,
		private QueryBus $queries,
		private GitHostings $hostings,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 */
	public function __invoke(ShowEnvironmentQuery $query): EnvironmentView
	{
		$environment = $this->step->environmentOf($query->project);
		$host = $this->queries->ask(new FindHostQuery($environment->hostId()), HostView::class);
		$running = $this->running($environment);

		$repository = $environment->repository();
		$offered = $environment->offeredHostKey();

		return new EnvironmentView(
			$environment->projectKey(),
			$host->key,
			$environment->providerKey(),
			$repository->sshAddress(),
			$this->hostings->for($repository->hosting)->deployKeyPage($repository),
			$environment->packages(),
			$environment->limits(),
			$environment->setupCommand(),
			$environment->startCommand(),
			$environment->stage()->value,
			$environment->deployKey(),
			$environment->containerName(),
			$running,
			$environment->lastFailure(),
			$environment->lastFailureAt(),
			$environment->activity(),
			$environment->isTaken() ? $environment->activityStartedAt() : null,
			$environment->activityLog(),
			$environment->stopCommand(),
			$environment->commandsFrom(),
			array_map(static fn (ProjectSetup $setup): array => $setup->toArray(), $environment->setups()),
			array_map(static fn (Service $service): array => $service->toArray(), $environment->services()),
			$host->address,
			$repository->hosting->value,
			$repository->address->user,
			$repository->address->host,
			null === $offered ? null : ['type' => $offered->type, 'fingerprint' => $offered->fingerprint()],
			self::files($environment),
			array_map(static fn (NeededFile $file): string => $file->path, $environment->missingFiles()),
			$environment->isBusy() && !$environment->isTaken(),
			$environment->stopAsked(),
			$environment->rebuildNeeded(),
			$environment->lastFailureStep(),
			array_map(self::problem(...), $environment->lastProblems()),
			array_map(self::problem(...), $environment->foreseen()),
			self::stamp($environment),
			CommandPrograms::of($environment->setupCommand(), $environment->startCommand(), $environment->stopCommand()),
		);
	}

	/**
	 * What tells one state of the page's forms and panes from another: the stage, what the clone
	 * offers, the services, the files, the commands and their source, the provider, a rebuild waiting.
	 */
	private static function stamp(Environment $environment): string
	{
		return substr(hash('sha256', (string) json_encode([
			$environment->stage()->value,
			array_map(static fn (ProjectSetup $setup): array => $setup->toArray(), $environment->setups()),
			array_map(static fn (Service $service): array => $service->toArray(), $environment->services()),
			array_map(static fn (NeededFile $file): string => $file->path, $environment->neededFiles()),
			array_map(static fn (PrivateFile $file): string => $file->path.$file->savedAt->getTimestamp(), $environment->privateFiles()),
			array_map(static fn (Problem $problem): string => $problem->key(), $environment->foreseen()),
			[$environment->commandsFrom(), $environment->setupCommand(), $environment->startCommand(), $environment->stopCommand()],
			[$environment->providerKey(), $environment->rebuildNeeded(), $environment->packages(), $environment->limits()],
		])), 0, 12);
	}

	/**
	 * A problem as the page shows it, with the Debian packages that would cure it when Barney knows
	 * them: the ones that bring a missing program, the ones a command tried to install as root.
	 *
	 * @return array{kind: string, subject: ?string, evidence: string, packages: list<string>}
	 */
	private static function problem(Problem $problem): array
	{
		$packages = match ($problem->kind) {
			ProblemKind::MissingProgram => ProgramPackages::for((string) $problem->subject),
			ProblemKind::NeedsRoot => array_values(array_filter(explode(' ', (string) $problem->subject), static fn (string $package): bool => '' !== $package)),
			default => [],
		};

		return [...$problem->toArray(), 'packages' => $packages];
	}

	/**
	 * Whether the container runs, as the sampler last saw it: it gives figures (running), or its
	 * feed ended (not running, or its host does not answer); null when the sampler has nothing
	 * current about it (never built, or the sampler itself is not running).
	 */
	private function running(Environment $environment): ?bool
	{
		$figures = $this->figures->latest();
		$project = $figures?->projects[$environment->projectKey()] ?? null;
		if (null === $figures || null === $project || $this->clock->now()->getTimestamp() - $figures->takenAt->getTimestamp() > ContainerFiguresHandler::CURRENT_FOR) {
			return null;
		}

		return null !== $project->total;
	}

	/**
	 * The files the project needs, in the order found, then the other private files Barney keeps:
	 * their paths, why they are needed, what their template holds (to start them from), and when
	 * kept, when they were saved.
	 *
	 * @return list<array{path: string, readBy: ?string, template: ?string, templateText: ?string, savedAt: ?\DateTimeImmutable}>
	 */
	private static function files(Environment $environment): array
	{
		$files = [];
		foreach ($environment->neededFiles() as $needed) {
			$files[$needed->path] = ['path' => $needed->path, 'readBy' => $needed->readBy, 'template' => $needed->template, 'templateText' => $needed->templateText, 'savedAt' => $environment->privateFile($needed->path)?->savedAt];
		}
		foreach ($environment->privateFiles() as $kept) {
			$files[$kept->path] ??= ['path' => $kept->path, 'readBy' => null, 'template' => null, 'templateText' => null, 'savedAt' => $kept->savedAt];
		}

		return array_values($files);
	}
}
