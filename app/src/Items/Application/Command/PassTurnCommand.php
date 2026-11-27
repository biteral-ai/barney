<?php

declare(strict_types=1);

namespace App\Items\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Items, Application: the item now waits for someone else: Lenny when the owner has written, the
 * owner when Lenny has answered. Only within the item's own project.
 */
final readonly class PassTurnCommand implements Command
{
	public function __construct(
		public string $projectId,
		public string $itemId,
		public string $turn,
	) {
	}
}
