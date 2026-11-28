<?php

declare(strict_types=1);

namespace App\Jobs\Presentation\Twig;

use App\Jobs\Application\Query\JobListQuery;
use App\Jobs\Application\Query\JobListView;
use App\Jobs\Presentation\Http\JobsController;
use App\Projects\Application\Port\CurrentProject;
use App\Shared\Application\Bus\QueryBus;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Jobs, Presentation: the current project's jobs in the left column (`<twig:Jobs:List />`): its
 * folders with their jobs, the jobs in no folder, then the archived ones. `current` is the open
 * job's id, if any. Template: templates/components/Jobs/List.html.twig.
 */
#[AsTwigComponent('Jobs:List', template: 'components/Jobs/List.html.twig')]
final class JobList
{
	public const string CSRF_ID = JobsController::CSRF_ID;

	public ?string $current = null;

	private ?JobListView $list = null;

	public function __construct(
		private readonly QueryBus $queries,
		private readonly CurrentProject $currentProject,
	) {
	}

	public function list(): ?JobListView
	{
		$project = $this->currentProject->get();

		return null === $project ? null : $this->list ??= $this->queries->ask(new JobListQuery($project->id), JobListView::class);
	}
}
