<?php

declare(strict_types=1);

namespace App\Backups\Infrastructure\Installation;

use App\Backups\Application\Port\Maintenance;
use App\Shared\Application\Port\MaintenanceMode;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

/**
 * Backups, Infrastructure: Maintenance with the shared maintenance mode, and the workers told to
 * stop after what they are doing (`messenger:stop-workers`); their containers start them again
 * (`restart: unless-stopped`), on the restored database and key.
 */
final readonly class FileMaintenance implements Maintenance
{
	public function __construct(
		private MaintenanceMode $flag,
		#[Autowire('%kernel.project_dir%')]
		private string $projectDir,
	) {
	}

	public function begin(): void
	{
		$this->flag->on();
	}

	public function end(): void
	{
		$this->flag->off();
	}

	public function restartWorkers(): void
	{
		$process = new Process(['php', 'bin/console', 'messenger:stop-workers'], $this->projectDir, null, null, 60);
		$process->run();
		if (!$process->isSuccessful()) {
			throw new \RuntimeException('The workers could not be told to start again: '.trim($process->getErrorOutput()));
		}
	}
}
