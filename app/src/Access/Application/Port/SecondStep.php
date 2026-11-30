<?php

declare(strict_types=1);

namespace App\Access\Application\Port;

/**
 * Access, Application port: whether this installation asks for the authenticator's code besides
 * the password (always, but in a development installation that says otherwise).
 */
interface SecondStep
{
	/**
	 * Marks a sign-in whose code was checked already (the end of a setup, which proves the password
	 * and the authenticator's code on its own form): its second step is not asked again.
	 */
	public const string DONE_AT_SETUP = 'access.secondStepDoneAtSetup';

	public function isRequired(): bool;
}
