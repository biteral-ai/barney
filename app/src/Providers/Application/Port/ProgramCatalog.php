<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\ProviderModel;

/**
 * Providers, Application port: checks a credential with the provider that issued it and lists the
 * models its account offers, in one request that spends no tokens
 * (docs/decisions/2026-11-30-providers-from-the-project.md). Made from Barney itself, in the
 * worker: no work host and no project are needed, and no AI runs.
 */
interface ProgramCatalog
{
	/**
	 * The models the account behind this credential offers that the program can run, the newest of
	 * each family marked current, most capable first.
	 *
	 * @return list<ProviderModel>
	 *
	 * @throws CredentialRefusedByProvider when the provider refuses the credential
	 * @throws \RuntimeException           when the provider cannot be reached or answers otherwise
	 */
	public function listModels(CredentialKind $kind, #[\SensitiveParameter] string $credential): array;
}
