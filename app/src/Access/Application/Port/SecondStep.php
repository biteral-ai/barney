<?php

declare(strict_types=1);

namespace App\Access\Application\Port;

/**
 * Access, Application port: whether this installation asks for the authenticator's code besides
 * the password (always, but in a development installation that says otherwise).
 */
interface SecondStep
{
	public function isRequired(): bool;
}
