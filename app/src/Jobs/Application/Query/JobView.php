<?php

declare(strict_types=1);

namespace App\Jobs\Application\Query;

use App\Jobs\Domain\Job\Job;

/**
 * Jobs, Application read model: one job as the list and the job's screen show it.
 *
 * Phase, turn and source are their enum values (`building`, `owner`, `sentry`); the interface
 * turns them into words through its translations. `title` is null while the job waits for one.
 */
final readonly class JobView
{
	public function __construct(
		public string $id,
		public ?string $title,
		public string $source,
		public string $phase,
		public string $turn,
		public \DateTimeImmutable $openedAt,
		public \DateTimeImmutable $waitingSince,
		public \DateTimeImmutable $lastActivityAt,
		public ?string $folderId,
		public bool $archived,
	) {
	}

	public static function of(Job $job): self
	{
		return new self(
			$job->id()->toString(),
			$job->title(),
			$job->source()->value,
			$job->phase()->value,
			$job->turn()->value,
			$job->openedAt(),
			$job->waitingSince(),
			$job->lastActivityAt(),
			$job->folderId()?->toString(),
			$job->isArchived(),
		);
	}
}
