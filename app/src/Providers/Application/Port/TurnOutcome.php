<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

/**
 * Providers, Application: what a turn produced: the reply, the session to resume, the tokens per
 * model, the limits if the provider reported them, and what the program says the turn cost, in US
 * dollars (its own reckoning at the models' list prices; null when it says nothing), whether the
 * provider refused the credential (an expired or revoked token, a deleted key; the reply then
 * holds its words), and the provider's words when it refused the turn for another lasting reason
 * (`providerError`: no credit left, no access; never a passing one such as being overloaded).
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
		public ?float $cost = null,
		public bool $credentialRefused = false,
		public ?string $providerError = null,
	) {
	}

	public function totalTokens(): int
	{
		return array_sum(array_map(static fn (ModelTokens $tokens): int => $tokens->total(), $this->tokens));
	}
}
