<?php

declare(strict_types=1);

namespace App\Hosts\Presentation\Console;

use App\Hosts\Application\Command\CheckHostCommand;
use App\Hosts\Application\Command\HostCheck;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Hosts, Presentation: `barney:hosts:check <key>`. Connects and says whether the host can run
 * environments.
 */
#[AsCommand(name: 'barney:hosts:check', description: 'Check that a work host can run environments')]
final readonly class CheckHostConsoleCommand
{
	public function __construct(private CommandBus $commands)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('The host\'s key (sarge)')]
		string $key,
	): int {
		try {
			$check = $this->commands->dispatch(new CheckHostCommand($key));
		} catch (DomainException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		\assert($check instanceof HostCheck);
		$check->ok ? $io->success($check->report) : $io->error($check->report);

		return $check->ok ? Command::SUCCESS : Command::FAILURE;
	}
}
