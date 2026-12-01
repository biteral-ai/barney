<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

use App\Environments\Domain\Environment\Repository;
use App\Environments\Domain\Environment\RepositoryHosting;

/**
 * Environments, Application port: every hosting a repository can be on, and the one an address
 * the owner gives names.
 */
interface GitHostings
{
	/**
	 * The repository an address names: a page or HTTPS address on GitHub, GitLab or Bitbucket, or
	 * any SSH address (one on a server none of them runs is the owner's own).
	 *
	 * @throws \InvalidArgumentException an address that names no repository
	 */
	public function read(string $address): Repository;

	public function for(RepositoryHosting $kind): GitHosting;
}
