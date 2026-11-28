<?php

declare(strict_types=1);

namespace App\Backups\Domain\Plan;

/**
 * Backups, Domain port: where the backup plan is kept.
 */
interface BackupPlanRepository
{
	/**
	 * The plan, or the default one when none was saved yet.
	 */
	public function get(): BackupPlan;

	public function save(BackupPlan $plan): void;
}
