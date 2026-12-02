<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Console;

use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Environments, Presentation: `barney:environments:show <project>`.
 */
#[AsCommand(name: 'barney:environments:show', description: 'Show a project\'s environment')]
final readonly class ShowEnvironmentConsoleCommand
{
	public function __construct(private QueryBus $queries)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('The project\'s key (litmind)')]
		string $project,
	): int {
		try {
			$view = $this->queries->ask(new ShowEnvironmentQuery($project), EnvironmentView::class);
		} catch (DomainException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		$io->definitionList(
			['Stage' => $view->stage],
			['Container' => $view->container.' on '.$view->host.' ('.(null === $view->running ? 'state unknown' : ($view->running ? 'running' : 'not running')).')'],
			['Provider' => $view->provider ?? 'none'],
			['Repository' => $view->repository],
			['Deploy key' => $view->deployKey ?? 'not made yet'],
			['Packages' => [] === $view->packages ? 'none' : implode(', ', $view->packages)],
			['Limits' => [] === $view->limits ? 'none' : implode(', ', $view->limits)],
			['Setup' => $view->setupCommand ?? 'none'],
			['Start' => $view->startCommand ?? 'none'],
			['Last failure' => $view->lastFailure ?? 'none'],
			['Running now' => null === $view->activity ? 'nothing' : $view->activity.' since '.$view->activityStartedAt?->format('H:i:s').' UTC'],
		);
		if ('' !== $view->activityLog) {
			$io->section('Output of the last step (its end)');
			$io->writeln(mb_substr($view->activityLog, -3000));
		}

		return Command::SUCCESS;
	}
}
