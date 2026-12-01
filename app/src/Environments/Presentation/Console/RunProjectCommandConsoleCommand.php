<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Console;

use App\Environments\Application\Command\RunProjectCommandCommand;
use App\Environments\Application\Command\StartEnvironmentStepCommand;
use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Environments, Presentation: `barney:environments:run <project> setup|start|stop`. Runs the project's
 * own setup or start command in its environment, showing its output as it comes; with
 * `--background`, the worker runs it and `barney:environments:show` follows it.
 */
#[AsCommand(name: 'barney:environments:run', description: 'Run a project\'s setup or start command in its environment')]
final readonly class RunProjectCommandConsoleCommand
{
	public function __construct(private CommandBus $commands)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		OutputInterface $output,
		#[Argument('The project\'s key (litmind)')]
		string $project,
		#[Argument('setup, start or stop')]
		string $which,
		#[Option('Hand it to the worker and return at once')]
		bool $background = false,
	): int {
		if (!\in_array($which, [RunProjectCommandCommand::SETUP, RunProjectCommandCommand::START, RunProjectCommandCommand::STOP], true)) {
			$io->error('Say setup, start or stop.');

			return Command::FAILURE;
		}
		if ($background) {
			try {
				$this->commands->dispatch(new StartEnvironmentStepCommand($project, $which));
			} catch (DomainException|\InvalidArgumentException $refused) {
				$io->error($refused->getMessage());

				return Command::FAILURE;
			}
			$io->success('The worker is running it. Follow it with barney:environments:show '.$project);

			return Command::SUCCESS;
		}
		try {
			$run = $this->commands->dispatch(new RunProjectCommandCommand($project, $which, static function (string $chunk) use ($output): void {
				$output->write($chunk, false, OutputInterface::OUTPUT_RAW);
			}));
		} catch (DomainException|ContainerFailure $failed) {
			$io->error($failed->getMessage());

			return Command::FAILURE;
		}
		\assert($run instanceof CommandRun);
		$run->succeeded() ? $io->success('The '.$which.' command of "'.$project.'" finished.') : $io->error('The '.$which.' command ended with code '.$run->exitCode.'.');

		return $run->succeeded() ? Command::SUCCESS : Command::FAILURE;
	}
}
