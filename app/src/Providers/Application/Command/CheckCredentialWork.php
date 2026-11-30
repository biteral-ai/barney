<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Application\Bus\QuickWork;

/**
 * Providers, Application: the check of a provider's credential, done by the quick worker
 * (CheckCredentialWorkHandler): one request to the provider, seconds at most.
 */
final readonly class CheckCredentialWork implements QuickWork
{
	public function __construct(public string $key)
	{
	}
}
