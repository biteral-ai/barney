<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Access, Application: invite a person, or invite again someone who lost what they sign in with.
 * Answers with the one-time setup token, which is shown once and stored nowhere.
 *
 * The name is needed for a new person and ignored for an existing one.
 */
final readonly class InvitePersonCommand implements Command
{
	public function __construct(
		public string $email,
		public ?string $name = null,
	) {
	}
}
