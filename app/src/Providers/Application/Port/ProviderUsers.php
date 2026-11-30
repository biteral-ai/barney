<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

/**
 * Providers, Application port: which projects use a provider, so one in use is never removed
 * from under them. Answered by Environments, where a project's provider is kept.
 */
interface ProviderUsers
{
	/**
	 * The names of the projects whose environment uses the provider.
	 *
	 * @return list<string>
	 */
	public function projectsUsing(string $provider): array;
}
