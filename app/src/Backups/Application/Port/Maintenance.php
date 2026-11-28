<?php

declare(strict_types=1);

namespace App\Backups\Application\Port;

/**
 * Backups, Application port: what a restore needs around it: every page answering that Barney is
 * being restored while it happens, and the workers starting again afterwards, on the restored
 * database and key.
 */
interface Maintenance
{
	public function begin(): void;

	public function end(): void;

	public function restartWorkers(): void;
}
