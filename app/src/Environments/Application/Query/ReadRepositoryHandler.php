<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Environments\Application\Port\GitHostings;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Environments, Application: answers ReadRepositoryQuery.
 */
#[AsQueryHandler]
final readonly class ReadRepositoryHandler
{
	public function __construct(private GitHostings $hostings)
	{
	}

	/**
	 * @throws \InvalidArgumentException an address that names no repository
	 */
	public function __invoke(ReadRepositoryQuery $query): RepositoryView
	{
		$repository = $this->hostings->read($query->address);

		return new RepositoryView($repository->name(), $repository->hosting->value, $repository->sshAddress());
	}
}
