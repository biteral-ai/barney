<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Access\Domain\Person\EmailAddress;
use App\Access\Domain\Person\PersonRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Exception\NotFound;

/**
 * Access, Application: handles RemoveProfileImageCommand. The file stays in the bucket, for the
 * backups that point at it (see SetProfileImageHandler).
 */
#[AsCommandHandler]
final readonly class RemoveProfileImageHandler
{
	public function __construct(
		private PersonRepository $people,
	) {
	}

	/**
	 * @throws NotFound when there is no such person
	 */
	public function __invoke(RemoveProfileImageCommand $command): void
	{
		$person = $this->people->findByEmail(EmailAddress::fromString($command->email)) ?? throw new NotFound('No such person.');
		if (null === $person->image()) {
			return;
		}
		$person->showImage(null);
		$this->people->save($person);
	}
}
