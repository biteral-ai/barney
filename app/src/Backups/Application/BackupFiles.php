<?php

declare(strict_types=1);

namespace App\Backups\Application;

/**
 * Backups, Application: the layout of a backup in the bucket: `backups/<name>/` holding the
 * database, the protected key and the manifest. The database is encrypted and bound to its name
 * and manifest (BackupCipher); a backup in any other form is refused, whatever its manifest says.
 */
final class BackupFiles
{
	public const string FOLDER = 'backups';

	public const string DATABASE = 'database.sqlite.gz';

	public const string KEY = 'key.json';

	public const string MANIFEST = 'manifest.json';

	/** The one form written and read: the database encrypted and bound to its backup (BackupCipher). */
	public const int FORMAT = 2;

	/** The largest database a backup may hold once decompressed, so a backup cannot exhaust memory. */
	public const int MAX_DATABASE_BYTES = 1 << 30;

	/**
	 * What a database is bound to: the backup's name and its manifest, as stored.
	 */
	public static function associated(string $name, string $manifest): string
	{
		return $name."\n".$manifest;
	}

	/**
	 * Files of the backups folder, grouped by backup, newest first. Folders not named as backups,
	 * and backups missing one of their files, are left out.
	 *
	 * @param list<array{name: string, size: int, modifiedAt: \DateTimeImmutable}> $files
	 *
	 * @return list<array{name: string, size: int, files: list<string>}>
	 */
	public static function group(array $files): array
	{
		$backups = [];
		foreach ($files as $file) {
			$parts = explode('/', $file['name'], 2);
			if (2 !== \count($parts) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}-\d{6}$/D', $parts[0])) {
				continue;
			}
			$backups[$parts[0]] ??= ['name' => $parts[0], 'size' => 0, 'files' => []];
			$backups[$parts[0]]['size'] += $file['size'];
			$backups[$parts[0]]['files'][] = $parts[1];
		}
		$whole = array_filter($backups, static fn (array $backup): bool => [] === array_diff([self::DATABASE, self::KEY, self::MANIFEST], $backup['files']));
		krsort($whole);

		return array_values($whole);
	}
}
