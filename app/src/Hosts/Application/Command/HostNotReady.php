<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Hosts, Application: Barney cannot act on this host yet: it does not exist, or its own SSH key was
 * never trusted (`barney:hosts:trust`).
 */
final class HostNotReady extends DomainException
{
	public static function unknown(string $host): self
	{
		return new self('There is no host "'.$host.'".');
	}

	public static function untrusted(string $host): self
	{
		return new self('The SSH key of "'.$host.'" is not trusted yet. Check it with barney:hosts:trust '.$host.'.');
	}
}
