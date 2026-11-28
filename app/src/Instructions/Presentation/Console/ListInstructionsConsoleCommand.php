<?php

declare(strict_types=1);

namespace App\Instructions\Presentation\Console;

use App\Instructions\Application\Query\InstructionsView;
use App\Instructions\Application\Query\ListInstructionsQuery;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Instructions, Presentation: `barney:instructions:list <scope>`.
 */
#[AsCommand(name: 'barney:instructions:list', description: 'List the guides, rules and skills of every project or of one')]
final readonly class ListInstructionsConsoleCommand
{
	public function __construct(private QueryBus $queries)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('global, or a project\'s key')]
		string $scope,
	): int {
		try {
			$files = $this->queries->ask(new ListInstructionsQuery($scope), InstructionsView::class)->files;
		} catch (DomainException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		$rows = [];
		foreach ($files as $file) {
			$rows[] = [$file->kind, $file->name, $file->description ?? '', mb_strlen($file->body).' characters', $file->updatedAt->format('Y-m-d H:i')];
		}
		$io->table(['Kind', 'Name', 'Description', 'Text', 'Updated (UTC)'], $rows);

		return Command::SUCCESS;
	}
}
