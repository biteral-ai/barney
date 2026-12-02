<?php

declare(strict_types=1);

namespace App\Runs\Domain\Turn;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Runs, Domain: the aggregate for one turn: the provider's program run once, in a project's
 * environment, on behalf of one job with the owner's message. Turns that checked a new provider,
 * before its credential was checked by Barney itself (2026-11-30), stay in the ledger without a job.
 *
 * It records what the ledger needs: when it ran, what the agent was doing (a short line per action,
 * as it happened), the reply, the session the next turn resumes, and the tokens per model. A turn
 * is followed through its journal in the container; `cursor` is how much of the journal has been
 * read, so a worker that restarts goes on where the last one stopped.
 *
 * Invariants:
 * - a turn belongs to one project for its whole life, and to one job unless it checked a provider;
 * - it answers the person (`answer`), names the job (`title`) or checked a provider (`check`, no
 *   new ones); the last two never resume a session;
 * - it moves queued, running, then finished or failed, never back;
 * - the tokens and the reply are recorded once, when it ends;
 * - progress keeps its last 200 lines.
 */
class Turn
{
	private string $status;

	private ?\DateTimeImmutable $startedAt = null;

	private ?\DateTimeImmutable $endedAt = null;

	private int $cursor = 0;

	private string $progress = '';

	private ?string $reply = null;

	private ?string $nextSessionId = null;

	/** @var list<array{model: string, input: int, output: int, cacheRead: int, cacheWrite: int}> */
	private array $tokens = [];

	private int $totalTokens = 0;

	private ?string $failure = null;

	/** When whoever waited for the turn was told how it ended. */
	private ?\DateTimeImmutable $announcedAt = null;

	/** How hard the program may think, one of its effort levels (checked when queued), or null. */
	private ?string $effort = null;

	/** The model it runs on, one of its program's models (checked when queued), or null for the default. */
	private ?string $model = null;

	private function __construct(
		private TurnId $id,
		private ProjectId $projectId,
		private string $projectKey,
		private ?string $jobId,
		private string $provider,
		private string $message,
		private ?string $resumedSessionId,
		private \DateTimeImmutable $queuedAt,
		private TurnPurpose $purpose,
	) {
		$this->status = TurnStatus::Queued->value;
	}

	public static function queue(TurnId $id, ProjectId $projectId, string $projectKey, string $jobId, string $provider, string $message, ?string $resumedSessionId, \DateTimeImmutable $now, ?string $effort = null, ?string $model = null): self
	{
		$turn = new self($id, $projectId, $projectKey, $jobId, $provider, self::validMessage($message), $resumedSessionId, $now, TurnPurpose::Answer);
		$turn->effort = $effort;
		$turn->model = $model;

		return $turn;
	}

	/**
	 * A turn that names the job from its first message.
	 */
	public static function queueTitle(TurnId $id, ProjectId $projectId, string $projectKey, string $jobId, string $provider, string $firstMessage, \DateTimeImmutable $now): self
	{
		return new self($id, $projectId, $projectKey, $jobId, $provider, self::validMessage($firstMessage), null, $now, TurnPurpose::Title);
	}

	private static function validMessage(string $message): string
	{
		$message = trim($message);
		if ('' === $message) {
			throw new \InvalidArgumentException('A turn needs a message.');
		}

		return $message;
	}

	public function purpose(): TurnPurpose
	{
		return $this->purpose;
	}

	public function start(\DateTimeImmutable $now): void
	{
		$this->move(TurnStatus::Queued, TurnStatus::Running);
		$this->startedAt = $now;
	}

	/**
	 * Records that more of the journal was read, and what the agent did in it.
	 *
	 * @param list<string> $lines
	 */
	public function read(int $bytes, array $lines): void
	{
		$this->cursor += $bytes;
		if ([] !== $lines) {
			$all = array_merge('' === $this->progress ? [] : explode("\n", $this->progress), $lines);
			$this->progress = implode("\n", \array_slice($all, -200));
		}
	}

	/**
	 * @param list<array{model: string, input: int, output: int, cacheRead: int, cacheWrite: int}> $tokens
	 */
	public function finish(string $reply, ?string $nextSessionId, array $tokens, \DateTimeImmutable $now): void
	{
		$this->move(TurnStatus::Running, TurnStatus::Finished);
		$this->reply = $reply;
		$this->nextSessionId = $nextSessionId;
		$this->tokens = $tokens;
		$this->totalTokens = array_sum(array_map(static fn (array $t): int => $t['input'] + $t['output'] + $t['cacheRead'] + $t['cacheWrite'], $tokens));
		$this->endedAt = $now;
	}

	/**
	 * @param list<array{model: string, input: int, output: int, cacheRead: int, cacheWrite: int}> $tokens what it used before failing, if known
	 */
	public function fail(string $why, array $tokens, \DateTimeImmutable $now): void
	{
		if (!$this->status()->isOpen()) {
			throw new \LogicException('This turn has already ended.');
		}
		$this->status = TurnStatus::Failed->value;
		$this->failure = mb_substr(trim($why), -2000);
		$this->tokens = $tokens;
		$this->totalTokens = array_sum(array_map(static fn (array $t): int => $t['input'] + $t['output'] + $t['cacheRead'] + $t['cacheWrite'], $tokens));
		$this->endedAt = $now;
	}

	/**
	 * Whoever waited for the turn (its conversation, its job's title) was told how it ended.
	 */
	public function announced(\DateTimeImmutable $now): void
	{
		if ($this->status()->isOpen()) {
			throw new \LogicException('A turn still open has nothing to announce.');
		}
		$this->announcedAt ??= $now;
	}

	/**
	 * Whether the turn ended and nobody was told yet.
	 */
	public function awaitsAnnouncing(): bool
	{
		return !$this->status()->isOpen() && null === $this->announcedAt;
	}

	public function id(): TurnId
	{
		return $this->id;
	}

	public function projectId(): ProjectId
	{
		return $this->projectId;
	}

	public function projectKey(): string
	{
		return $this->projectKey;
	}

	/**
	 * The job, which every turn but a check has.
	 */
	public function jobId(): ?string
	{
		return $this->jobId;
	}

	/**
	 * @throws \LogicException for a check, which has no job
	 */
	public function job(): string
	{
		return $this->jobId ?? throw new \LogicException('A check turn has no job.');
	}

	public function provider(): string
	{
		return $this->provider;
	}

	public function message(): string
	{
		return $this->message;
	}

	public function effort(): ?string
	{
		return $this->effort;
	}

	public function model(): ?string
	{
		return $this->model;
	}

	public function resumedSessionId(): ?string
	{
		return $this->resumedSessionId;
	}

	public function status(): TurnStatus
	{
		return TurnStatus::from($this->status);
	}

	public function cursor(): int
	{
		return $this->cursor;
	}

	public function progress(): string
	{
		return $this->progress;
	}

	public function reply(): ?string
	{
		return $this->reply;
	}

	public function nextSessionId(): ?string
	{
		return $this->nextSessionId;
	}

	/**
	 * @return list<array{model: string, input: int, output: int, cacheRead: int, cacheWrite: int}>
	 */
	public function tokens(): array
	{
		return $this->tokens;
	}

	public function totalTokens(): int
	{
		return $this->totalTokens;
	}

	public function failure(): ?string
	{
		return $this->failure;
	}

	public function queuedAt(): \DateTimeImmutable
	{
		return $this->queuedAt;
	}

	public function startedAt(): ?\DateTimeImmutable
	{
		return $this->startedAt;
	}

	public function endedAt(): ?\DateTimeImmutable
	{
		return $this->endedAt;
	}

	private function move(TurnStatus $from, TurnStatus $to): void
	{
		if ($this->status() !== $from) {
			throw new \LogicException('A turn cannot go from '.$this->status.' to '.$to->value.'.');
		}
		$this->status = $to->value;
	}
}
