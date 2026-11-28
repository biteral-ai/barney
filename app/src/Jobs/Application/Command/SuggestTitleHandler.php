<?php

declare(strict_types=1);

namespace App\Jobs\Application\Command;

use App\Jobs\Domain\Job\JobId;
use App\Jobs\Domain\Job\JobRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Application: handles SuggestTitleCommand.
 */
#[AsCommandHandler]
final readonly class SuggestTitleHandler
{
	public function __construct(
		private JobRepository $jobs,
	) {
	}

	/**
	 * @throws NotFound
	 */
	public function __invoke(SuggestTitleCommand $command): void
	{
		$job = $this->jobs->get(JobId::fromString($command->jobId), ProjectId::fromString($command->projectId));
		$title = $command->title ?? self::firstWords($command->firstMessage);
		if ($job->suggestTitle($title)) {
			$this->jobs->save($job);
		}
	}

	/**
	 * The message's first six words, on one line.
	 */
	public static function firstWords(string $message): string
	{
		$words = preg_split('/\s+/u', trim($message), -1, \PREG_SPLIT_NO_EMPTY);
		$words = false === $words ? [] : $words;
		$title = implode(' ', \array_slice($words, 0, 6));

		return mb_substr(\count($words) > 6 ? $title.'...' : $title, 0, 80);
	}
}
