<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Domain\Environment\NeededFile;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;

/**
 * Environments, Application: a file the project needs is not in the clone. Recognised where a tool
 * says so of a file it was told to read (Compose's `env file ... not found`, a bind mount of a
 * single file that Docker found missing), and where any tool misses a file that is, by its name,
 * one a repository does not hold (an `.env`, a `.local` override, a key, credentials). A file a
 * build step merely failed to make is not this: it would be no remedy to hand it over.
 */
final readonly class MissingFileSymptom implements Symptom
{
	public function found(string $step, string $output, ?CommandRun $run): array
	{
		$problems = [];
		$told = [
			'/env file (\S+) not found/',
			'/(?:secret|config) file (\S+)(?: does not exist| not found)/i',
			'/bind source path does not exist: (\S+)/',
			'/error mounting "([^"]+)" to rootfs.*not a directory/i',
		];
		foreach ($told as $pattern) {
			if (preg_match_all($pattern, $output, $matches) > 0) {
				foreach ($matches[1] as $path) {
					$this->add($problems, $path, $output);
				}
			}
		}
		if (preg_match_all('/(?:^|[\s:\'"`])((?:\/work\/[a-z][a-z0-9-]*\/|\.\/)?[A-Za-z0-9._][A-Za-z0-9._\/-]*)[\'"`]?: No such file or directory/m', $output, $matches) > 0) {
			foreach ($matches[1] as $path) {
				if (NeededFile::looksPrivate($path)) {
					$this->add($problems, $path, $output);
				}
			}
		}

		return array_values($problems);
	}

	/**
	 * @param array<string, Problem> $problems
	 */
	private function add(array &$problems, string $path, string $output): void
	{
		// As the clone names it: without the clone's own folder (`/work/<key>/`) or a leading `./`.
		$path = (string) preg_replace('#^(/work/[a-z][a-z0-9-]*/|\./)#', '', trim($path, '\'"`,.;:'));
		if ('' === $path || str_starts_with($path, '/') || str_contains($path, '..')) {
			return;
		}
		$problems[$path] ??= new Problem(ProblemKind::MissingFile, $path, Diagnosis::lines($output, '/'.preg_quote($path, '/').'/', 2));
	}
}
