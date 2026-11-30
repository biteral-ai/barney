<?php

declare(strict_types=1);

namespace App\Backups\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Backups, Application: the passphrase backups are protected with, typed twice. Backups made from
 * now on need it to be restored; older ones keep the passphrase they were made with.
 */
final readonly class SetBackupPassphraseCommand implements Command
{
	public const int MIN_LENGTH = 12;

	/**
	 * @param string $current the passphrase in use, which a new one replaces only when it is given
	 */
	public function __construct(
		#[\SensitiveParameter]
		public string $passphrase,
		#[\SensitiveParameter]
		public string $again,
		#[\SensitiveParameter]
		public string $current = '',
	) {
	}
}
