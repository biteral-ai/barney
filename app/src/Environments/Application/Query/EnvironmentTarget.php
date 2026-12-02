<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

/**
 * Environments, Application read model: where to run something for a project, whether a step runs
 * there (`busy`), and whether its image is out of date (`imageOutdated`: another provider, its
 * program updated), in which case nothing runs on it until it is rebuilt; `rebuildFailure` says
 * why the last rebuild of an outdated image failed, null when none was tried or it is under way.
 */
final readonly class EnvironmentTarget
{
	public function __construct(
		public string $hostId,
		public string $container,
		public string $workingDirectory,
		public ?string $provider,
		public bool $busy = false,
		public bool $imageOutdated = false,
		public ?string $rebuildFailure = null,
	) {
	}
}
