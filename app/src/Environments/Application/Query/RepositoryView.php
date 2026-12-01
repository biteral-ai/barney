<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

/**
 * Environments, Application read model: a repository named by an address.
 */
final readonly class RepositoryView
{
	/**
	 * @param string $hosting a RepositoryHosting
	 */
	public function __construct(
		public string $name,
		public string $hosting,
		public string $sshAddress,
	) {
	}
}
