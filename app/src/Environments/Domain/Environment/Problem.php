<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: why a step stopped, or would (docs/decisions/2026-12-01-saying-why.md):
 * the cause (ProblemKind), what it is about (`subject`: a path, a program, an image, a variable),
 * and the lines that show it (`evidence`, as the tool printed them).
 *
 * Invariants: the subject is at most 200 characters on one line; the evidence at most
 * MAX_EVIDENCE characters, its end kept.
 */
final readonly class Problem
{
	public const int MAX_EVIDENCE = 1500;

	public ?string $subject;

	public string $evidence;

	public function __construct(
		public ProblemKind $kind,
		?string $subject = null,
		string $evidence = '',
	) {
		$subject = null === $subject ? null : trim((string) preg_replace('/\s+/', ' ', $subject));
		$this->subject = null === $subject || '' === $subject ? null : mb_substr($subject, 0, 200);
		$this->evidence = mb_substr(trim($evidence), -self::MAX_EVIDENCE);
	}

	/**
	 * What tells it from another: its cause and what it is about.
	 */
	public function key(): string
	{
		return $this->kind->value.':'.($this->subject ?? '');
	}

	/**
	 * @return array{kind: string, subject: ?string, evidence: string}
	 */
	public function toArray(): array
	{
		return ['kind' => $this->kind->value, 'subject' => $this->subject, 'evidence' => $this->evidence];
	}

	/**
	 * @param array<mixed> $stored
	 */
	public static function fromArray(array $stored): self
	{
		return new self(
			ProblemKind::tryFrom(\is_string($stored['kind'] ?? null) ? $stored['kind'] : '') ?? ProblemKind::Unknown,
			\is_string($stored['subject'] ?? null) ? $stored['subject'] : null,
			\is_string($stored['evidence'] ?? null) ? $stored['evidence'] : '',
		);
	}
}
