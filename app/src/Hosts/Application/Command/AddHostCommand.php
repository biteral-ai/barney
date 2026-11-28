<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Hosts, Application: add a work host. Barney makes the key pair; answers with the host's id.
 */
final readonly class AddHostCommand implements Command
{
	public function __construct(
		public string $key,
		public string $name,
		public string $address,
		public int $port = 22,
		public string $user = 'barney',
	) {
	}
}
