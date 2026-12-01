<?php

declare(strict_types=1);

namespace App\Terminals\Application\Query;

use App\Environments\Application\Query\EnvironmentOutput;
use App\Environments\Application\Query\EnvironmentOutputs;
use App\Environments\Application\Query\ListEnvironmentOutputsQuery;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Application\Bus\QueryBus;

/**
 * Terminals, Application: handles TerminalsQuery from the other contexts' own queries: each
 * project's environment that has run a step (Environments) is a terminal titled with the
 * project's name (Projects). A source with nothing printed is left out until it runs.
 */
#[AsQueryHandler]
final readonly class TerminalsHandler
{
	public function __construct(private QueryBus $queries)
	{
	}

	public function __invoke(TerminalsQuery $query): TerminalsView
	{
		$outputs = [];
		foreach ($this->queries->ask(new ListEnvironmentOutputsQuery(), EnvironmentOutputs::class)->outputs as $output) {
			$outputs[$output->project] = $output;
		}

		$terminals = [];
		foreach ($this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects as $project) {
			$output = $outputs[$project->key] ?? null;
			if (null === $output || (!$output->running && '' === $output->text)) {
				continue;
			}
			$terminals[] = new Terminal(
				Terminal::keyOfProject($project->key),
				$project->name,
				(string) $output->startedAt->getTimestamp(),
				self::stateOf($output),
				$output->heardAt ?? $output->startedAt,
				$output->text,
				Terminal::versionOf($output->text),
			);
		}

		return new TerminalsView($terminals);
	}

	private static function stateOf(EnvironmentOutput $output): string
	{
		if ($output->running) {
			return Terminal::RUNNING;
		}

		return $output->failed ? Terminal::FAILED : Terminal::DONE;
	}
}
