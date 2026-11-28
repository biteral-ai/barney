<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Console;

use App\Environments\Application\Command\CloneRepositoryCommand;
use App\Environments\Application\Port\ContainerFailure;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Environments, Presentation: `barney:environments:clone <project>`. Clones the repository into
 * the environment, or fetches it.
 */
#[AsCommand(name: 'barney:environments:clone', description: 'Clone or fetch a project\'s repository in its environment')]
final readonly class CloneRepositoryConsoleCommand
{
	public function __construct(private CommandBus $commands)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('The project\'s key (litmind)')]
		string $project,
	): int {
		try {
			$output = $this->commands->dispatch(new CloneRepositoryCommand($project));
		} catch (DomainException|ContainerFailure $failed) {
			$io->error($failed->getMessage());

			return Command::FAILURE;
		}
		\assert(\is_string($output));
		if ('' !== $output) {
			$io->writeln($output);
		}
		$io->success('The repository of "'.$project.'" is in its environment.');

		return Command::SUCCESS;
	}
}
