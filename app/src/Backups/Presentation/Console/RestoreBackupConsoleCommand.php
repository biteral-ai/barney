<?php

declare(strict_types=1);

namespace App\Backups\Presentation\Console;

use App\Backups\Application\RestoreBackup;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Backups, Presentation: `barney:backups:restore <backup>`, for when the screens cannot be
 * reached. Same warnings and confirmation as the screen; the passphrase is asked without showing
 * it.
 */
#[AsCommand(name: 'barney:backups:restore', description: 'Restore the installation from a backup in its bucket; everything done since is lost')]
final readonly class RestoreBackupConsoleCommand
{
	public function __construct(private RestoreBackup $restore)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument(description: 'The backup, as listed in Settings, Backups (2026-11-28-104500)')]
		string $backup,
	): int {
		$io->warning([
			'Restoring '.$backup.' puts Barney back as it was then.',
			'Everything done since is lost for good: jobs, conversations, settings, people.',
		]);
		$passphrase = $io->askHidden('The backups passphrase');
		$confirmation = $io->ask('Type '.RestoreBackup::CONFIRMATION.' to go ahead');
		if (!\is_string($passphrase) || !\is_string($confirmation)) {
			$io->error('Nothing was restored.');

			return Command::FAILURE;
		}
		try {
			$this->restore->restore($backup, $passphrase, $confirmation);
		} catch (DomainException|\InvalidArgumentException|\RuntimeException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		$io->success('Restored '.$backup.'. The workers are starting again on it; everyone signs in again.');

		return Command::SUCCESS;
	}
}
