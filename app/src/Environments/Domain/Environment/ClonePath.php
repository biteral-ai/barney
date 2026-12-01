<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: a file's path inside the clone, as a private file or a file the project
 * needs is named (docs/decisions/2026-12-01-private-files.md).
 *
 * Invariants: relative, 1 to 200 letters, digits, dots, dashes, underscores and slashes; no empty
 * part, no `.` or `..` part (it cannot climb out of the clone), nothing inside `.git` (git's own
 * files are not the project's).
 */
final class ClonePath
{
	/**
	 * @throws \InvalidArgumentException
	 */
	public static function clean(string $path): string
	{
		$path = trim($path);
		if (1 !== preg_match('/^[A-Za-z0-9._-][A-Za-z0-9._\/-]{0,199}$/D', $path)) {
			throw new \InvalidArgumentException('A file\'s path is relative to the repository: letters, digits, dots, dashes, underscores and slashes.');
		}
		$parts = explode('/', $path);
		foreach ($parts as $part) {
			if ('' === $part || '.' === $part || '..' === $part) {
				throw new \InvalidArgumentException('A file\'s path cannot have an empty, "." or ".." part.');
			}
		}
		if ('.git' === $parts[0]) {
			throw new \InvalidArgumentException('A file\'s path cannot be inside .git.');
		}

		return $path;
	}
}
