<?php

declare(strict_types=1);

namespace App\Jobs\Application\Query;

use App\Jobs\Domain\Job\JobId;
use App\Jobs\Domain\Job\JobRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Application: handles ShowJobQuery.
 */
#[AsQueryHandler]
final readonly class ShowJobHandler
{
	public function __construct(private JobRepository $jobs)
	{
	}

	/**
	 * @throws NotFound
	 */
	public function __invoke(ShowJobQuery $query): JobView
	{
		try {
			$jobId = JobId::fromString($query->jobId);
		} catch (\InvalidArgumentException) {
			throw new NotFound('No such job.');
		}

		return JobView::of($this->jobs->get($jobId, ProjectId::fromString($query->projectId)));
	}
}
