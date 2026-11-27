<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Access\Domain\Person\PersonId;
use App\Access\Domain\Person\PersonRepository;
use App\Access\Domain\Person\RecoveryCode;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Port\Secrets;

/**
 * Access, Application: handles UseRecoveryCodeCommand.
 */
#[AsCommandHandler]
final readonly class UseRecoveryCodeHandler
{
	public function __construct(
		private PersonRepository $people,
		private Secrets $secrets,
	) {
	}

	public function __invoke(UseRecoveryCodeCommand $command): bool
	{
		$person = $this->people->find(PersonId::fromString($command->personId));
		if (null === $person) {
			return false;
		}
		$used = $person->useRecoveryCode($this->secrets->fingerprint(RecoveryCode::normalise($command->code)));
		if ($used) {
			$this->people->save($person);
		}

		return $used;
	}
}
