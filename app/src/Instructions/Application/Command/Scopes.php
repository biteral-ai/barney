<?php

declare(strict_types=1);

namespace App\Instructions\Application\Command;

use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Instructions, Application: turns a scope as people write it (`global`, or a project's key) into
 * the project it means, null for the globals.
 */
final readonly class Scopes
{
	public const string GLOBAL = 'global';

	public function __construct(private QueryBus $queries)
	{
	}

	/**
	 * @throws NotFound
	 */
	public function project(string $scope): ?ProjectId
	{
		if (self::GLOBAL === $scope) {
			return null;
		}

		return ProjectId::fromString($this->queries->ask(new FindProjectByKeyQuery($scope), ProjectView::class)->id);
	}
}
