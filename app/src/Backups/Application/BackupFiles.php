<?php

declare(strict_types=1);

namespace App\Backups\Application;

/**
 * Backups, Application: the layout of a backup in the bucket: `backups/<name>/` holding the
 * database, the protected key and the manifest.
 */
final class BackupFiles
{
	public const string FOLDER = 'backups';

	public const string DATABASE = 'database.sqlite.gz';

	public const string KEY = 'key.json';

	public const string MANIFEST = 'manifest.json';

	public const int FORMAT = 1;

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
			if (2 !== \count($parts) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}-\d{6}$/', $parts[0])) {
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
