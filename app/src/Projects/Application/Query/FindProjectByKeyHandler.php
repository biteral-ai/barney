<?php

declare(strict_types=1);

namespace App\Projects\Application\Query;

use App\Projects\Domain\Project\ProjectKey;
use App\Projects\Domain\Project\ProjectRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Exception\NotFound;

/**
 * Projects, Application: handles FindProjectByKeyQuery.
 */
#[AsQueryHandler]
final readonly class FindProjectByKeyHandler
{
	public function __construct(private ProjectRepository $projects)
	{
	}

	/**
	 * @throws NotFound
	 */
	public function __invoke(FindProjectByKeyQuery $query): ProjectView
	{
		try {
			$key = ProjectKey::fromString($query->key);
		} catch (\InvalidArgumentException) {
			throw new NotFound('No project has the key "'.$query->key.'".');
		}
		$project = $this->projects->findByKey($key) ?? throw new NotFound('No project has the key "'.$query->key.'".');

		return ProjectView::of($project);
	}
}
