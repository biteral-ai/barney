<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Providers, Application: the models a turn of this provider may run on. Answers ModelsView.
 */
final readonly class ModelsQuery implements Query
{
	public function __construct(public string $provider)
	{
	}
}
