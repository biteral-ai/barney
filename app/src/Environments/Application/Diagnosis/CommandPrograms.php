<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

/**
 * Environments, Application: the programs a shell command calls by name, as far as its text
 * says: the first word of each of its parts (between `&&`, `||`, `;`, `|` and line ends), past
 * the variables set before it. What a part calls through a path (`./bin/setup`), a variable, or a
 * shell's own word (`cd`, `export`, `if`) is not a program to look for; what the programs then
 * call themselves (a Makefile's recipes) is only known once they run.
 */
final class CommandPrograms
{
	/** A shell's own words, which no image lacks. */
	private const array SHELL = ['cd', 'export', 'echo', 'printf', 'test', '[', '[[', 'if', 'then', 'else', 'elif', 'fi', 'for', 'do', 'done', 'while', 'until', 'case', 'esac', 'set', 'unset', 'source', '.', 'exit', 'return', 'true', 'false', 'exec', 'eval', 'read', 'wait', 'trap', 'umask', ':', '{', '}', '(', ')', '!', 'command', 'time', 'env', 'nohup'];

	private const int MOST = 20;

	/**
	 * @return list<string>
	 */
	public static function of(?string ...$commands): array
	{
		$programs = [];
		foreach (self::parts(...$commands) as $words) {
			$program = $words[0] ?? '';
			if (1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]*$/D', $program) && !\in_array($program, self::SHELL, true)) {
				$programs[$program] = $program;
			}
		}

		return \array_slice(array_values($programs), 0, self::MOST);
	}

	/**
	 * Whether a part of the commands asks to be root (`sudo`).
	 */
	public static function wantRoot(?string ...$commands): bool
	{
		foreach (self::parts(...$commands) as $words) {
			if ('sudo' === ($words['sudo'] ?? null)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Each part's words, past the variables set before it and past `sudo` (kept under `sudo`).
	 *
	 * @return list<array<int|string, string>>
	 */
	private static function parts(?string ...$commands): array
	{
		$parts = [];
		foreach ($commands as $command) {
			foreach (explode("\n", (string) preg_replace('/&&|\|\||[;|]/', "\n", (string) $command)) as $part) {
				$words = array_values(array_filter(explode(' ', trim((string) preg_replace('/\s+/', ' ', $part))), static fn (string $word): bool => '' !== $word));
				while ([] !== $words && 1 === preg_match('/^[A-Za-z_][A-Za-z0-9_]*=/', $words[0])) {
					array_shift($words);
				}
				$kept = [];
				if ('sudo' === ($words[0] ?? null)) {
					$kept['sudo'] = 'sudo';
					array_shift($words);
					while ([] !== $words && str_starts_with($words[0], '-')) {
						array_shift($words);
					}
				}
				if ([] !== $words || [] !== $kept) {
					$parts[] = [...$kept, ...$words];
				}
			}
		}

		return $parts;
	}
}
