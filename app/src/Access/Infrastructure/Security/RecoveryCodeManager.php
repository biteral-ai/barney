<?php

declare(strict_types=1);

namespace App\Access\Infrastructure\Security;

use App\Access\Application\Command\UseRecoveryCodeCommand;
use App\Access\Domain\Person\PersonId;
use App\Access\Domain\Person\PersonRepository;
use App\Access\Domain\Person\RecoveryCode;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Port\Secrets;
use Scheb\TwoFactorBundle\Security\TwoFactor\Backup\BackupCodeManagerInterface;

/**
 * Access, Infrastructure: lets the second step of signing in accept a recovery code in place of
 * the authenticator's code, and spends the code when it does.
 */
final readonly class RecoveryCodeManager implements BackupCodeManagerInterface
{
	public function __construct(
		private PersonRepository $people,
		private Secrets $secrets,
		private CommandBus $commands,
	) {
	}

	public function isBackupCode(object $user, #[\SensitiveParameter] string $code): bool
	{
		if (!$user instanceof SecurityPerson || !RecoveryCode::looksLikeOne($code)) {
			return false;
		}
		$person = $this->people->find(PersonId::fromString($user->id));

		return null !== $person && $person->holdsRecoveryCode($this->secrets->fingerprint(RecoveryCode::normalise($code)));
	}

	public function invalidateBackupCode(object $user, #[\SensitiveParameter] string $code): void
	{
		if ($user instanceof SecurityPerson) {
			$this->commands->dispatch(new UseRecoveryCodeCommand($user->id, $code));
		}
	}
}
