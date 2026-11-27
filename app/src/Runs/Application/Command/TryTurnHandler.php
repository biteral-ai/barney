<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Providers\Application\Command\ReportLimitsCommand;
use App\Providers\Application\Port\TurnOutcome;
use App\Providers\Application\Query\ReadTurnQuery;
use App\Runs\Application\Port\TurnRunner;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;

/**
 * Runs, Application: handles TryTurnCommand: one read-only turn outside any item, waited for here.
 */
#[AsCommandHandler]
final readonly class TryTurnHandler
{
	public function __construct(
		private TurnPreparation $preparation,
		private TurnRunner $runner,
		private QueryBus $queries,
		private CommandBus $commands,
	) {
	}

	public function __invoke(TryTurnCommand $command): TurnOutcome
	{
		$target = $this->preparation->target($command->project);
		$turnId = 'try-'.bin2hex(random_bytes(6));
		$prepared = $this->preparation->prepare($target, $command->project, $turnId, $command->message, null);
		$output = '';
		try {
			$this->runner->start($target, $turnId, $prepared['files'], $prepared['turn']);
			$deadline = time() + 600;
			do {
				usleep(500_000);
				$read = $this->runner->read($target, $turnId, \strlen($output));
				$output .= $read->output;
			} while (null === $read->exitCode && time() < $deadline);
		} finally {
			$this->runner->clean($target, $turnId);
		}

		$outcome = $this->queries->ask(new ReadTurnQuery((string) $target->provider, $output), TurnOutcome::class);
		if (null !== $outcome->limits) {
			$this->commands->dispatch(new ReportLimitsCommand((string) $target->provider, $outcome->limits));
		}

		return $outcome;
	}
}
