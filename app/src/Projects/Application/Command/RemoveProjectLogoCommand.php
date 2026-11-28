<?php

declare(strict_types=1);

namespace App\Projects\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Projects, Application: the project shows its initial again; its logo file leaves the bucket.
 */
final readonly class RemoveProjectLogoCommand implements Command
{
	public function __construct(public string $projectId)
	{
	}
}
