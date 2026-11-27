<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

/**
 * Hosts, Application: a new SSH key pair, the private half in OpenSSH form.
 */
final readonly class KeyPair
{
	public function __construct(
		#[\SensitiveParameter]
		public string $privateKey,
		public string $publicKey,
	) {
	}
}
