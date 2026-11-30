<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

use App\Providers\Domain\Provider\CredentialKind;

/**
 * Providers, Application port: how a program is paid for: the kinds of credential it takes and
 * the environment variable it reads each from.
 */
interface ProgramCredentials
{
	/**
	 * The kinds of credential the program can be paid with, the one to propose first.
	 *
	 * @return non-empty-list<CredentialKind>
	 */
	public function credentialKinds(): array;

	/**
	 * The environment variable the program reads this kind of credential from.
	 *
	 * @throws \InvalidArgumentException for a kind not in credentialKinds()
	 */
	public function credentialVariable(CredentialKind $kind): string;
}
