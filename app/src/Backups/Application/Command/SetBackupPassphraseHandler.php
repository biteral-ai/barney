<?php

declare(strict_types=1);

namespace App\Backups\Application\Command;

use App\Backups\Application\Port\InstallationKey;
use App\Backups\Application\Port\KeyProtection;
use App\Backups\Application\Port\WrongPassphrase;
use App\Backups\Domain\Plan\BackupPlanRepository;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Backups, Application: handles SetBackupPassphraseCommand. A passphrase already in use is replaced
 * only by whoever knows it: the one given must open the key it protects now.
 */
#[AsCommandHandler]
final readonly class SetBackupPassphraseHandler
{
	public function __construct(
		private BackupPlanRepository $plans,
		private InstallationKey $key,
		private KeyProtection $protection,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when the two differ or the passphrase is too short
	 * @throws WrongPassphrase           when a passphrase is in use and the one given is not it
	 */
	public function __invoke(SetBackupPassphraseCommand $command): void
	{
		if ($command->passphrase !== $command->again) {
			throw new \InvalidArgumentException('The two passphrases are not the same.');
		}
		if (mb_strlen($command->passphrase) < SetBackupPassphraseCommand::MIN_LENGTH) {
			throw new \InvalidArgumentException('Choose a passphrase of at least '.SetBackupPassphraseCommand::MIN_LENGTH.' characters. A few unrelated words are easy to remember and hard to guess.');
		}
		$plan = $this->plans->get();
		$protected = $plan->protectedKey();
		if (null !== $protected) {
			$this->protection->unprotect($protected, $command->current);
		}
		$plan->protect($this->protection->protect($this->key->current(), $command->passphrase));
		$this->plans->save($plan);
	}
}
