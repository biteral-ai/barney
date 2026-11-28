<?php

declare(strict_types=1);

namespace App\Instructions\Presentation\Console;

use App\Instructions\Application\Command\RemoveInstructionCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Instructions, Presentation: `barney:instructions:remove <scope> <kind> <name>`.
 */
#[AsCommand(name: 'barney:instructions:remove', description: 'Remove a guide, rule or skill')]
final readonly class RemoveInstructionConsoleCommand
{
	public function __construct(private CommandBus $commands)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('global, or a project\'s key')]
		string $scope,
		#[Argument('guide, rule or skill')]
		string $kind,
		#[Argument('Its name')]
		string $name,
	): int {
		try {
			$removed = $this->commands->dispatch(new RemoveInstructionCommand($scope, $kind, $name));
		} catch (DomainException|\InvalidArgumentException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		true === $removed ? $io->success('Removed.') : $io->warning('There was no '.$kind.' "'.$name.'" there.');

		return Command::SUCCESS;
	}
}
