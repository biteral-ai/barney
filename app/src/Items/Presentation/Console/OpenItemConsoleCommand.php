<?php

declare(strict_types=1);

namespace App\Items\Presentation\Console;

use App\Items\Application\Command\OpenItemCommand;
use App\Items\Domain\Item\Source;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\NotFound;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Items, Presentation: `lenny:items:open <project> <title> [--source=backlog]`, opens an item from
 * the command line until the triage roles and the interface can.
 */
#[AsCommand(name: 'lenny:items:open', description: 'Open an item in a project')]
final readonly class OpenItemConsoleCommand
{
	public function __construct(
		private CommandBus $commands,
		private QueryBus $queries,
	) {
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('The project\'s key (litmind)')]
		string $project,
		#[Argument('What the item is about')]
		string $title,
		#[Option('Where it came from: backlog, sentry, papercut or conversation')]
		string $source = 'backlog',
	): int {
		if (null === Source::tryFrom($source)) {
			$io->error('Unknown source "'.$source.'". Use backlog, sentry, papercut or conversation.');

			return Command::FAILURE;
		}
		try {
			$found = $this->queries->ask(new FindProjectByKeyQuery($project), ProjectView::class);
			$id = $this->commands->dispatch(new OpenItemCommand($found->id, $title, $source));
		} catch (NotFound|\InvalidArgumentException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		$io->success('Item opened in '.$project.': '.(is_scalar($id) || $id instanceof \Stringable ? (string) $id : ''));

		return Command::SUCCESS;
	}
}
