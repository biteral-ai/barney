<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Providers, Application: check a provider's credential with the provider and list its account's
 * models again, in the background (CheckCredentialWork). Returns at once.
 */
final readonly class CheckCredentialCommand implements Command
{
	public function __construct(public string $key)
	{
	}
}
