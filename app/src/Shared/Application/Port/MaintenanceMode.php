<?php

declare(strict_types=1);

namespace App\Shared\Application\Port;

/**
 * Shared kernel, Application port: whether Barney is under maintenance (a backup being restored).
 * While it is, every page answers 503 (Shared\Presentation\Http\MaintenanceListener). Every process
 * sees the change at once.
 */
interface MaintenanceMode
{
	public function isOn(): bool;

	public function on(): void;

	public function off(): void;
}
