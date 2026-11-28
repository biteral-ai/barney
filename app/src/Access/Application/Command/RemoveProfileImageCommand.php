<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Access, Application: the person shows their initials again; their image leaves the bucket.
 */
final readonly class RemoveProfileImageCommand implements Command
{
	public function __construct(public string $email)
	{
	}
}
