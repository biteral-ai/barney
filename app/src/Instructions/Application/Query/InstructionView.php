<?php

declare(strict_types=1);

namespace App\Instructions\Application\Query;

/**
 * Instructions, Application read model: one instruction file, for listing and editing.
 */
final readonly class InstructionView
{
	public function __construct(
		public string $kind,
		public string $name,
		public ?string $description,
		public string $body,
		public \DateTimeImmutable $updatedAt,
	) {
	}
}
