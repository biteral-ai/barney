<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

/**
 * Providers, Application: what a turn produced: the reply, the session to resume, the tokens per
 * model, and the limits if the provider reported them.
 */
final readonly class TurnOutcome
{
	/**
	 * @param list<ModelTokens> $tokens
	 */
	public function __construct(
		public string $reply,
		public ?string $sessionId,
		public bool $failed,
		public array $tokens,
		public ?ReportedLimits $limits,
	) {
	}

	public function totalTokens(): int
	{
		return array_sum(array_map(static fn (ModelTokens $tokens): int => $tokens->total(), $this->tokens));
	}
}
