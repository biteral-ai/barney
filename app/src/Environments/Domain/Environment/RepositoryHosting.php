<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: where a project's repository is kept (docs/decisions/2026-12-01-repository-hostings.md).
 * Each has its class behind the GitHostings port: the addresses it reads, the SSH key it
 * publishes, the page where a deploy key is added. A server of the owner's own publishes no key:
 * its key is read and the owner confirms it.
 */
enum RepositoryHosting: string
{
	case GitHub = 'github';
	case GitLab = 'gitlab';
	case Bitbucket = 'bitbucket';
	case OwnServer = 'own';
}
