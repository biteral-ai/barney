<?php

declare(strict_types=1);

namespace App\Backups\Infrastructure\Persistence;

use App\Backups\Domain\Plan\BackupPlan;
use App\Backups\Domain\Plan\BackupPlanRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Backups, Infrastructure: the backup plan in the database (table `backups_plan`).
 */
final readonly class DoctrineBackupPlanRepository implements BackupPlanRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function get(): BackupPlan
	{
		return $this->entities->find(BackupPlan::class, BackupPlan::ID) ?? BackupPlan::default();
	}

	public function save(BackupPlan $plan): void
	{
		$this->entities->persist($plan);
		$this->entities->flush();
	}
}
