<?php

declare(strict_types=1);

namespace App\Runs\Presentation\Console;

use App\Providers\Application\Port\TurnOutcome;
use App\Runs\Application\Command\TryTurnCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Runs, Presentation: `barney:runs:try <project> <message>`. Asks the project's agent one question,
 * reading only, and shows the reply, the tokens and the limits.
 */
#[AsCommand(name: 'barney:runs:try', description: 'Ask a project\'s agent one read-only question')]
final readonly class TryTurnConsoleCommand
{
	public function __construct(private CommandBus $commands)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('The project\'s key (litmind)')]
		string $project,
		#[Argument('The question')]
		string $message,
	): int {
		try {
			$outcome = $this->commands->dispatch(new TryTurnCommand($project, $message));
		} catch (DomainException|\RuntimeException $failed) {
			$io->error($failed->getMessage());

			return Command::FAILURE;
		}
		\assert($outcome instanceof TurnOutcome);
		$io->section('Reply');
		$io->writeln('' === $outcome->reply ? '(none)' : $outcome->reply);
		$io->section('Tokens');
		foreach ($outcome->tokens as $tokens) {
			$io->writeln(\sprintf('%s: %s in, %s out, %s read from cache, %s written to cache', $tokens->model, number_format($tokens->input), number_format($tokens->output), number_format($tokens->cacheRead), number_format($tokens->cacheWrite)));
		}
		if (null !== $outcome->cost) {
			$io->writeln('Cost, as the program reckons it: $'.number_format($outcome->cost, 4));
		}
		if (null !== $outcome->limits && null !== $outcome->limits->weeklyUtilization) {
			$io->writeln('Weekly limit used: '.round($outcome->limits->weeklyUtilization * 100).'%');
		}
		$outcome->failed ? $io->error('The turn ended in an error.') : $io->success('Session '.$outcome->sessionId);

		return $outcome->failed ? Command::FAILURE : Command::SUCCESS;
	}
}
