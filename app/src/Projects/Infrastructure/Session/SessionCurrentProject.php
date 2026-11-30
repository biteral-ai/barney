<?php

declare(strict_types=1);

namespace App\Projects\Infrastructure\Session;

use App\Projects\Application\Port\CurrentProject;
use App\Projects\Application\Query\ProjectView;
use App\Projects\Domain\Project\ProjectRepository;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Projects, Infrastructure: the current project, remembered in the person's session.
 *
 * A stale choice (a project removed since) is no choice: the person lands on the dashboard and
 * chooses again. When people have accounts, the choice moves to the
 * account so it follows them across browsers.
 */
final readonly class SessionCurrentProject implements CurrentProject
{
	private const string SESSION_KEY = 'projects.current';

	public function __construct(
		private RequestStack $requests,
		private ProjectRepository $projects,
	) {
	}

	public function get(): ?ProjectView
	{
		$chosen = $this->requests->getSession()->get(self::SESSION_KEY);
		if (is_string($chosen)) {
			try {
				$project = $this->projects->find(ProjectId::fromString($chosen));
				if (null !== $project) {
					return ProjectView::of($project);
				}
			} catch (\InvalidArgumentException) {
			}
		}

		return null;
	}

	public function choose(ProjectId $id): void
	{
		if (null === $this->projects->find($id)) {
			throw new NotFound('No such project.');
		}
		$this->requests->getSession()->set(self::SESSION_KEY, $id->toString());
	}

	public function clear(): void
	{
		$this->requests->getSession()->remove(self::SESSION_KEY);
	}
}
