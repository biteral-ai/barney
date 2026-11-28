<?php

declare(strict_types=1);

namespace App\Instructions\Presentation\Console;

use App\Instructions\Application\Command\WriteInstructionCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Instructions, Presentation: `barney:instructions:write <scope> <kind> <name> [--description]`,
 * with the text on standard input. Until the Settings screen edits them.
 */
#[AsCommand(name: 'barney:instructions:write', description: 'Write a guide, rule or skill for every project or for one (text on standard input)')]
final readonly class WriteInstructionConsoleCommand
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
		#[Argument('Lowercase words joined by dashes (house-style)')]
		string $name,
		#[Option('What a skill is for: how the agent knows when to use it')]
		?string $description = null,
	): int {
		$body = (string) stream_get_contents(\STDIN);
		try {
			$this->commands->dispatch(new WriteInstructionCommand($scope, $kind, $name, $body, $description));
		} catch (DomainException|\InvalidArgumentException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		$io->success(ucfirst($kind).' "'.$name.'" written for '.('global' === $scope ? 'every project' : '"'.$scope.'"').'.');

		return Command::SUCCESS;
	}
}
