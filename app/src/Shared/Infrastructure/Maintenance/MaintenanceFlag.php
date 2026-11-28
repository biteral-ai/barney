<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Maintenance;

use App\Shared\Application\Port\MaintenanceMode;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Shared kernel, Infrastructure: MaintenanceMode as a file in Barney's data folder
 * (`var/maintenance`), so every process sees it at once.
 */
final readonly class MaintenanceFlag implements MaintenanceMode
{
	public function __construct(
		#[Autowire('%kernel.project_dir%/var/maintenance')]
		private string $path,
	) {
	}

	public function isOn(): bool
	{
		return is_file($this->path);
	}

	public function on(): void
	{
		file_put_contents($this->path, date(\DATE_ATOM));
	}

	public function off(): void
	{
		if (is_file($this->path)) {
			unlink($this->path);
		}
	}
}
