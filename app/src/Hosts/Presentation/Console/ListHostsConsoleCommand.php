<?php

declare(strict_types=1);

namespace App\Hosts\Presentation\Console;

use App\Hosts\Application\Query\HostsView;
use App\Hosts\Application\Query\ListHostsQuery;
use App\Shared\Application\Bus\QueryBus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Hosts, Presentation: `barney:hosts:list`.
 */
#[AsCommand(name: 'barney:hosts:list', description: 'List the work hosts')]
final readonly class ListHostsConsoleCommand
{
	public function __construct(private QueryBus $queries)
	{
	}

	public function __invoke(SymfonyStyle $io): int
	{
		$rows = [];
		foreach ($this->queries->ask(new ListHostsQuery(), HostsView::class)->hosts as $host) {
			$rows[] = [
				$host->key,
				$host->user.'@'.$host->address.':'.$host->port,
				$host->trustedFingerprint ?? 'not trusted yet',
				null === $host->lastCheckOk ? 'never checked' : ($host->lastCheckOk ? 'ok' : 'failed').' ('.$host->lastCheckReport.')',
			];
		}
		$io->table(['Host', 'Connects as', 'Its key', 'Last check'], $rows);

		return Command::SUCCESS;
	}
}
