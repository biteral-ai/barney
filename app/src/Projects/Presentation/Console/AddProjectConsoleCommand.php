<?php

declare(strict_types=1);

namespace App\Projects\Presentation\Console;

use App\Projects\Application\Command\AddProjectCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Projects, Presentation: `barney:projects:add <key> <name>`, adds a project from the command line
 * until the Settings screen can.
 */
#[AsCommand(name: 'barney:projects:add', description: 'Add a project')]
final readonly class AddProjectConsoleCommand
{
	public function __construct(private CommandBus $commands)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('Short name: lowercase letters, digits and dashes (litmind)')]
		string $key,
		#[Argument('Name shown in the interface (Litmind)')]
		string $name,
	): int {
		try {
			$this->commands->dispatch(new AddProjectCommand($key, $name));
		} catch (DomainException|\InvalidArgumentException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		$io->success('Project "'.$key.'" added.');

		return Command::SUCCESS;
	}
}
