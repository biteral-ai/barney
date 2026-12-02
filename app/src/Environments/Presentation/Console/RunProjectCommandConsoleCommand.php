<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Console;

use App\Environments\Application\Command\EnvironmentSteps;
use App\Environments\Application\Command\StartEnvironmentStepCommand;
use App\Environments\Application\Command\StepRunner;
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
	public function __construct(
		private CommandBus $commands,
		private StepRunner $steps,
	) {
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
		if (!\in_array($which, [EnvironmentSteps::SETUP, EnvironmentSteps::START, EnvironmentSteps::STOP], true)) {
			$io->error('Say setup, start or stop.');

			return Command::FAILURE;
		}
		try {
			if ($background) {
				$this->commands->dispatch(new StartEnvironmentStepCommand($project, $which));
				$io->success('The worker is running it. Follow it with barney:environments:show '.$project);

				return Command::SUCCESS;
			}
			$failure = $this->steps->now($project, $which, static function (string $chunk) use ($output): void {
				$output->write($chunk, false, OutputInterface::OUTPUT_RAW);
			});
		} catch (DomainException|\InvalidArgumentException $refused) {
			$failure = $refused->getMessage();
		}
		if (null !== $failure) {
			$io->error($failure);

			return Command::FAILURE;
		}
		$io->success('The '.$which.' command of "'.$project.'" finished.');

		return Command::SUCCESS;
	}
}
