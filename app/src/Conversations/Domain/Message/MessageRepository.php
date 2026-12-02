<?php

declare(strict_types=1);

namespace App\Conversations\Domain\Message;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Conversations, Domain port: where messages are kept.
 */
interface MessageRepository
{
	public function add(Message $message): void;

	/**
	 * Whether Barney's message for this turn is kept already (its end was told before).
	 */
	public function hasOfTurn(ProjectId $projectId, string $turnId): bool;

	/**
	 * One job's conversation, oldest first, within its project only.
	 *
	 * @return list<Message>
	 */
	public function ofJob(ProjectId $projectId, string $jobId): array;

	/**
	 * Deletes every message of the job, for good.
	 */
	public function removeOfJob(ProjectId $projectId, string $jobId): void;

	/**
	 * Deletes every message of the project (when it is removed).
	 */
	public function removeOfProject(ProjectId $projectId): void;
}
