<?php

declare(strict_types=1);

namespace App\Jobs\Domain\Job;

use App\Jobs\Domain\Folder\FolderId;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Domain: the aggregate for one piece of work: a defect, a request or a question, from the
 * moment it is written until it ships or is parked.
 *
 * Its state is two things: the phase (where it is in its life, Phase) and the turn (who it waits
 * for, Turn). Around them, how the person keeps it: its title, the folder it is in, whether it is
 * archived.
 *
 * Invariants:
 * - it belongs to one project for its whole life;
 * - a new job starts in discussion, waiting for the owner;
 * - phases move only as Phase::canMoveTo allows;
 * - a closed job (shipped or parked) waits for nobody, and an open one always waits for someone;
 * - `waitingSince` is the moment the current turn began; `lastActivityAt` the last time anything
 *   happened to it (the list is ordered by it);
 * - a job started from a conversation has no title until one is suggested from its first message;
 *   once the person names it, a suggestion no longer replaces their title;
 * - a title is 1 to 200 characters.
 */
class Job
{
	public const int TITLE_MAX = 200;

	private function __construct(
		private JobId $id,
		private ProjectId $projectId,
		private ?string $title,
		private bool $titleByPerson,
		private Source $source,
		private Phase $phase,
		private Turn $turn,
		private \DateTimeImmutable $openedAt,
		private \DateTimeImmutable $waitingSince,
		private \DateTimeImmutable $lastActivityAt,
		private ?FolderId $folderId,
		private ?\DateTimeImmutable $archivedAt,
	) {
	}

	/**
	 * A job written with its title, from the backlog or found by a role.
	 *
	 * @throws \InvalidArgumentException when the title is empty or too long
	 */
	public static function open(JobId $id, ProjectId $projectId, string $title, Source $source, \DateTimeImmutable $now): self
	{
		return new self($id, $projectId, self::validTitle($title), true, $source, Phase::Discussion, Turn::Owner, $now, $now, $now, null, null);
	}

	/**
	 * A job the person starts by writing to Barney: it has no title yet.
	 */
	public static function start(JobId $id, ProjectId $projectId, \DateTimeImmutable $now): self
	{
		return new self($id, $projectId, null, false, Source::Conversation, Phase::Discussion, Turn::Owner, $now, $now, $now, null, null);
	}

	/**
	 * The person names the job. From now on, suggestions are ignored.
	 *
	 * @throws \InvalidArgumentException when the title is empty or too long
	 */
	public function rename(string $title): void
	{
		$this->title = self::validTitle($title);
		$this->titleByPerson = true;
	}

	/**
	 * A title suggested from the job's first message. Taken only while the person has not named it.
	 *
	 * @return bool whether it was taken
	 */
	public function suggestTitle(string $title): bool
	{
		if ($this->titleByPerson) {
			return false;
		}
		$title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
		if ('' === $title) {
			return false;
		}
		$this->title = mb_substr($title, 0, self::TITLE_MAX);

		return true;
	}

	/**
	 * Moves the job to another phase, waiting for the given party (nobody, when the phase is
	 * closed).
	 *
	 * @throws IllegalMove
	 */
	public function moveTo(Phase $phase, Turn $turn, \DateTimeImmutable $now): void
	{
		if (!$this->phase->canMoveTo($phase)) {
			throw IllegalMove::phase($this->phase, $phase);
		}
		self::assertTurnFits($phase, $turn);
		$this->phase = $phase;
		$this->turn = $turn;
		$this->waitingSince = $now;
		$this->lastActivityAt = $now;
	}

	/**
	 * Hands the job to another party without changing its phase: the owner replied, Barney
	 * stopped to ask, a migration now waits outside.
	 *
	 * @throws IllegalMove
	 */
	public function handTo(Turn $turn, \DateTimeImmutable $now): void
	{
		self::assertTurnFits($this->phase, $turn);
		if ($turn !== $this->turn) {
			$this->turn = $turn;
			$this->waitingSince = $now;
		}
		$this->lastActivityAt = $now;
	}

	/**
	 * Puts the job in one of its project's folders, or out of any (null). The caller checks the
	 * folder is the project's.
	 */
	public function fileIn(?FolderId $folderId): void
	{
		$this->folderId = $folderId;
	}

	public function archive(\DateTimeImmutable $now): void
	{
		$this->archivedAt ??= $now;
	}

	public function unarchive(): void
	{
		$this->archivedAt = null;
	}

	private static function validTitle(string $title): string
	{
		$title = trim($title);
		if ('' === $title || mb_strlen($title) > self::TITLE_MAX) {
			throw new \InvalidArgumentException('A job needs a title of 1 to '.self::TITLE_MAX.' characters.');
		}

		return $title;
	}

	private static function assertTurnFits(Phase $phase, Turn $turn): void
	{
		if ($phase->isClosed() !== (Turn::Nobody === $turn)) {
			throw IllegalMove::turn($phase, $turn);
		}
	}

	public function id(): JobId
	{
		return $this->id;
	}

	public function projectId(): ProjectId
	{
		return $this->projectId;
	}

	public function title(): ?string
	{
		return $this->title;
	}

	public function isTitleByPerson(): bool
	{
		return $this->titleByPerson;
	}

	public function source(): Source
	{
		return $this->source;
	}

	public function phase(): Phase
	{
		return $this->phase;
	}

	public function turn(): Turn
	{
		return $this->turn;
	}

	public function openedAt(): \DateTimeImmutable
	{
		return $this->openedAt;
	}

	public function waitingSince(): \DateTimeImmutable
	{
		return $this->waitingSince;
	}

	public function lastActivityAt(): \DateTimeImmutable
	{
		return $this->lastActivityAt;
	}

	public function folderId(): ?FolderId
	{
		return $this->folderId;
	}

	public function archivedAt(): ?\DateTimeImmutable
	{
		return $this->archivedAt;
	}

	public function isArchived(): bool
	{
		return null !== $this->archivedAt;
	}
}
