<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Console;

use App\Environments\Application\Command\EnvironmentSteps;
use App\Environments\Application\Command\StepRunner;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Environments, Presentation: `barney:environments:clone <project>`. Clones the repository into
 * the environment, or fetches it. On a server of the owner's own whose key they have not
 * confirmed, it only reads that key: they confirm it on the project's page.
 */
#[AsCommand(name: 'barney:environments:clone', description: 'Clone or fetch a project\'s repository in its environment')]
final readonly class CloneRepositoryConsoleCommand
{
	public function __construct(
		private StepRunner $steps,
		private QueryBus $queries,
	) {
	}

	public function __invoke(
		SymfonyStyle $io,
		OutputInterface $output,
		#[Argument('The project\'s key (litmind)')]
		string $project,
	): int {
		try {
			$failure = $this->steps->now($project, EnvironmentSteps::CLONE, static function (string $chunk) use ($output): void {
				$output->write($chunk, false, OutputInterface::OUTPUT_RAW);
			});
		} catch (DomainException|\InvalidArgumentException $refused) {
			$failure = $refused->getMessage();
		}
		if (null !== $failure) {
			$io->error($failure);

			return Command::FAILURE;
		}
		if (null !== $this->queries->ask(new ShowEnvironmentQuery($project), EnvironmentView::class)->offeredHostKey) {
			$io->warning('Confirm the server\'s key on the project\'s page in Settings, Projects; the repository is then cloned.');

			return Command::SUCCESS;
		}
		$io->success('The repository of "'.$project.'" is in its environment.');

		return Command::SUCCESS;
	}
}
