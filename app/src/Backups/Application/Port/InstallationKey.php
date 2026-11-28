<?php

declare(strict_types=1);

namespace App\Backups\Application\Port;

/**
 * Backups, Application port: the installation's secret key (BARNEY_SECRETS_KEY), which every stored
 * secret was encrypted with. A restored database is only usable with the key it was made with.
 */
interface InstallationKey
{
	public function current(): string;

	/**
	 * Makes another key the installation's, in its environment file. Processes read it when they
	 * start.
	 *
	 * @throws \RuntimeException
	 */
	public function replace(#[\SensitiveParameter] string $key): void;
}
