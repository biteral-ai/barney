<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

/**
 * Runs, Application read model: one turn of a job, for its conversation and the ledger.
 */
final readonly class TurnView
{
	/**
	 * @param list<string>                                                                         $progress
	 * @param list<array{model: string, input: int, output: int, cacheRead: int, cacheWrite: int}> $tokens
	 */
	public function __construct(
		public string $id,
		public string $status,
		public array $progress,
		public array $tokens,
		public int $totalTokens,
		public \DateTimeImmutable $queuedAt,
		public ?\DateTimeImmutable $startedAt,
		public ?\DateTimeImmutable $endedAt,
		public ?string $failure,
		public string $purpose = 'answer',
	) {
	}

	public function isAnswer(): bool
	{
		return 'answer' === $this->purpose;
	}

	public function isOpen(): bool
	{
		return \in_array($this->status, ['queued', 'running'], true);
	}

	public function seconds(): ?int
	{
		return null === $this->startedAt || null === $this->endedAt ? null : $this->endedAt->getTimestamp() - $this->startedAt->getTimestamp();
	}
}
