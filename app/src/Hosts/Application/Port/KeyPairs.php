<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

/**
 * Hosts, Application port: makes SSH key pairs (ed25519, no passphrase: the private half is
 * encrypted by Barney instead).
 */
interface KeyPairs
{
	public function generate(string $comment): KeyPair;
}
