<?php

declare(strict_types=1);

namespace App\Backups\Infrastructure\Installation;

use App\Backups\Application\Port\InstallationKey;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Backups, Infrastructure: the installation's key as `barney:install` keeps it, the
 * BARNEY_SECRETS_KEY line of `.env.local`. Replacing it rewrites that line (or adds it), and the
 * file's other lines stay as they were.
 */
final readonly class EnvFileInstallationKey implements InstallationKey
{
	public function __construct(
		#[Autowire(env: 'BARNEY_SECRETS_KEY')]
		#[\SensitiveParameter]
		private string $key,
		#[Autowire('%kernel.project_dir%/.env.local')]
		private string $file,
	) {
	}

	public function current(): string
	{
		return $this->key;
	}

	public function replace(#[\SensitiveParameter] string $key): void
	{
		if (1 !== preg_match('#^[A-Za-z0-9+/]{43}=$#D', $key)) {
			throw new \RuntimeException('The backup\'s key is not a key this Barney can use.');
		}
		$existing = is_file($this->file) ? (string) file_get_contents($this->file) : '';
		$line = 'BARNEY_SECRETS_KEY='.$key;
		$updated = 1 === preg_match('/^BARNEY_SECRETS_KEY=.*$/m', $existing)
			? (string) preg_replace('/^BARNEY_SECRETS_KEY=.*$/m', $line, $existing)
			: rtrim($existing, "\n").('' === $existing ? '' : "\n").$line."\n";
		$temporary = $this->file.'.restoring';
		// Made readable by the owner only from its first byte, not after it holds the key.
		$mask = umask(0o077);
		try {
			$written = file_put_contents($temporary, $updated);
		} finally {
			umask($mask);
		}
		if (false === $written || !chmod($temporary, 0o600) || !rename($temporary, $this->file)) {
			throw new \RuntimeException('The installation\'s key could not be written to .env.local.');
		}
	}
}
