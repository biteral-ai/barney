<?php

declare(strict_types=1);

namespace App\Backups\Application\Query;

use App\Backups\Application\BackupFiles;
use App\Backups\Domain\BackupName;
use App\Backups\Domain\Plan\BackupPlanRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Storage\Application\Query\FilesView;
use App\Storage\Application\Query\ListFilesQuery;
use App\Storage\Application\Query\StorageStatusQuery;
use App\Storage\Application\Query\StorageStatusView;

/**
 * Backups, Application: handles BackupsQuery.
 */
#[AsQueryHandler]
final readonly class BackupsHandler
{
	public function __construct(
		private BackupPlanRepository $plans,
		private QueryBus $queries,
	) {
	}

	public function __invoke(BackupsQuery $query): BackupsView
	{
		$plan = $this->plans->get();
		$connected = $this->queries->ask(new StorageStatusQuery(), StorageStatusView::class)->connected;
		$backups = [];
		$problem = null;
		if ($connected) {
			try {
				foreach (BackupFiles::group($this->queries->ask(new ListFilesQuery(BackupFiles::FOLDER), FilesView::class)->files) as $backup) {
					$backups[] = ['name' => $backup['name'], 'moment' => BackupName::fromString($backup['name'])->moment(), 'size' => $backup['size']];
				}
			} catch (DomainException $refused) {
				$problem = $refused->getMessage();
			}
		}

		return new BackupsView($connected, $plan->isEnabled(), $plan->frequency()->value, $plan->keep(), null !== $plan->protectedKey(), $plan->lastStartedAt(), $plan->lastSucceeded(), $plan->lastReport(), $backups, $problem);
	}
}
