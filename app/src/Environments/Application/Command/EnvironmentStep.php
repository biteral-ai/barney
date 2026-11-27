<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Environments, Application: what every step on an environment starts with: the project's
 * environment, found by the project's key.
 */
final readonly class EnvironmentStep
{
	public function __construct(
		private EnvironmentRepository $environments,
		private QueryBus $queries,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 */
	public function environmentOf(string $project): Environment
	{
		$view = $this->queries->ask(new FindProjectByKeyQuery($project), ProjectView::class);

		return $this->environments->ofProject(ProjectId::fromString($view->id)) ?? throw EnvironmentNotConfigured::of($project);
	}

	public function save(Environment $environment): void
	{
		$this->environments->save($environment);
	}
}
