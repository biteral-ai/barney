<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Console;

use App\Environments\Application\Port\ContainerReading;
use App\Environments\Application\Query\ContainerFiguresQuery;
use App\Environments\Application\Query\ContainerFiguresView;
use App\Shared\Application\Bus\QueryBus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Helper;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Environments, Presentation: `barney:environments:figures`, what the projects' containers use,
 * as the sampler last saved it.
 */
#[AsCommand(name: 'barney:environments:figures', description: 'Show what the projects\' containers use')]
final readonly class ShowFiguresConsoleCommand
{
	public function __construct(private QueryBus $queries)
	{
	}

	public function __invoke(SymfonyStyle $io): int
	{
		$view = $this->queries->ask(new ContainerFiguresQuery(), ContainerFiguresView::class);
		$figures = $view->figures;
		if (null === $figures) {
			$io->warning('No figures yet: the sampler (barney:environments:sample) has never run.');

			return Command::FAILURE;
		}
		if (!$view->current) {
			$io->warning('These figures are from '.$figures->takenAt->format('Y-m-d H:i:s').' UTC: the sampler is not running.');
		}
		foreach ($figures->hosts as $id => $host) {
			$io->writeln('Host '.$id.': '.Helper::formatMemory($host->memoryBytes).', '.$host->processors.' processors');
		}
		foreach ($figures->projects as $project) {
			$io->section($project->projectKey.' ('.$project->containerName.')');
			$rows = [];
			if (null !== $project->total) {
				$rows[] = ['everything in it', ...self::row($project->total)];
			}
			foreach ($project->containers as $container) {
				$rows[] = [$container->name, ...self::row($container)];
			}
			$io->table(['Container', 'CPU', 'Memory', 'Processes'], $rows);
			if (null !== $project->failure) {
				$io->writeln('The containers inside cannot be read: '.$project->failure);
			}
			$io->writeln(count($project->history).' points of history');
		}

		return Command::SUCCESS;
	}

	/**
	 * @return list<string>
	 */
	private static function row(ContainerReading $reading): array
	{
		return [number_format($reading->cpuPercent, 1).'%', Helper::formatMemory($reading->memoryBytes), (string) $reading->processes];
	}
}
