<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Domain\Exception\DomainException;

/**
 * Providers, Application: the provider does not exist, or has no credential yet.
 */
final class ProviderNotReady extends DomainException
{
	public static function unknown(string $key): self
	{
		return new self('There is no provider "'.$key.'". Add it with barney:providers:configure '.$key.'.');
	}

	public static function noCredential(string $key): self
	{
		return new self('The provider "'.$key.'" has no credential yet. Set it with barney:providers:credential '.$key.'.');
	}
}
