<?php

declare(strict_types=1);

namespace App\Access\Application\Port;

/**
 * Access, Application port: how often a person may try to confirm who they are. Each try counts,
 * right or wrong, so the password and the code cannot be guessed through it.
 */
interface ConfirmationThrottle
{
	/**
	 * Takes one try from the person's allowance; false when none is left.
	 */
	public function allow(string $email): bool;
}
