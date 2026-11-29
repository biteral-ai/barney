<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Console;

use App\Environments\Application\Figures\FiguresSampler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Environments, Presentation: `barney:environments:sample`, the `sampler` service. Reads what every
 * project's containers use until it is stopped (SIGTERM, SIGINT) or its time is up, when it ends
 * cleanly and Compose starts it again, so code changes are picked up as the workers' are.
 */
#[AsCommand(name: 'barney:environments:sample', description: 'Read what the projects\' containers use, until stopped')]
final readonly class SampleFiguresConsoleCommand
{
	private const int STEP_MICROSECONDS = 250_000;

	public function __construct(private FiguresSampler $sampler)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Option('Stop after this many seconds (0: never)')]
		int $timeLimit = 3600,
	): int {
		$stopped = false;
		pcntl_async_signals(true);
		foreach ([\SIGTERM, \SIGINT] as $signal) {
			pcntl_signal($signal, static function () use (&$stopped): void {
				$stopped = true;
			});
		}
		$until = 0 === $timeLimit ? null : time() + $timeLimit;
		$io->writeln('Reading the containers\' figures.');
		try {
			while (!$stopped && (null === $until || time() < $until)) {
				$this->sampler->step();
				usleep(self::STEP_MICROSECONDS);
			}
		} finally {
			$this->sampler->stop();
		}
		$io->writeln('Stopped.');

		return Command::SUCCESS;
	}
}
