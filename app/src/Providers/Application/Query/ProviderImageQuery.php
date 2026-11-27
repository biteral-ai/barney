<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Providers, Application: the Dockerfile lines that install a provider's program, for a project's
 * image. Answers a ProviderImageView.
 */
final readonly class ProviderImageQuery implements Query
{
	public function __construct(public string $key)
	{
	}
}
