<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Environments, Application: the repository an address the owner gives names, through the
 * hosting that keeps it (GitHostings): its name (a new project is called after it), where it is
 * kept and the SSH address it is cloned with.
 */
final readonly class ReadRepositoryQuery implements Query
{
	public function __construct(
		public string $address,
	) {
	}
}
