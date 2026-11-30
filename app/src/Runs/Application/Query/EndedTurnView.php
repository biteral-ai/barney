<?php

declare(strict_types=1);

namespace App\Runs\Application\Query;

/**
 * Runs, Application read model: a turn that ended, for the token ledger: who ran it, where, when,
 * and the tokens it used (a provider reports them when the turn ends, never while it runs).
 */
final readonly class EndedTurnView
{
	public function __construct(
		public string $projectKey,
		public string $provider,
		public \DateTimeImmutable $endedAt,
		public int $totalTokens,
		public bool $failed,
	) {
	}
}
