<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Console;

use App\Environments\Application\Command\CreateEnvironmentCommand;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Environments, Presentation: `barney:environments:create <project>`. Builds the image and starts
 * the container; prints the deploy key to add to the repository.
 */
#[AsCommand(name: 'barney:environments:create', description: 'Build and start a project\'s environment')]
final readonly class CreateEnvironmentConsoleCommand
{
	public function __construct(
		private CommandBus $commands,
		private QueryBus $queries,
	) {
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('The project\'s key (litmind)')]
		string $project,
	): int {
		$io->writeln('Building the image and starting the container. The first build takes a few minutes.');
		try {
			$key = $this->commands->dispatch(new CreateEnvironmentCommand($project));
		} catch (DomainException|ContainerFailure $failed) {
			$io->error($failed->getMessage());

			return Command::FAILURE;
		}
		\assert(\is_string($key));
		$view = $this->queries->ask(new ShowEnvironmentQuery($project), EnvironmentView::class);
		$io->success('The environment of "'.$project.'" runs in '.$view->container.'.');
		$io->writeln(null === $view->deployKeyPage
			? 'Add this deploy key to the keys of '.$view->sshUser.' on '.$view->sshServer.', read-only if the server allows it:'
			: 'Add this read-only deploy key to the repository ('.$view->deployKeyPage.'), leaving write access off:');
		$io->newLine();
		$io->writeln($key);
		$io->newLine();
		$io->writeln('Then clone it: barney:environments:clone '.$project);

		return Command::SUCCESS;
	}
}
