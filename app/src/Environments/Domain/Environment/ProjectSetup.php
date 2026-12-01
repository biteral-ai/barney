<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: one way the repository offers to set the project up, found when it was
 * cloned (docs/decisions/2026-12-01-project-tabs.md): the kind of file (a Makefile, a Taskfile, a
 * justfile, a Compose file, a package.json), its path in the clone, the setup, start and stop
 * commands it suggests, and the Debian packages those commands need that the image lacked.
 *
 * Invariants:
 * - the kind is one of KINDS, the path a relative path of letters, digits, dots, dashes,
 *   underscores and slashes;
 * - a command is null or 1 to 1000 characters;
 * - packages are Debian package names.
 */
final readonly class ProjectSetup
{
	/** The kinds, in the order the project's own way wins. */
	public const array KINDS = ['make', 'task', 'just', 'compose', 'node'];

	/**
	 * @param list<string> $packages
	 *
	 * @throws \InvalidArgumentException
	 */
	public function __construct(
		public string $kind,
		public string $file,
		public ?string $setup,
		public ?string $start,
		public ?string $stop,
		public array $packages = [],
	) {
		if (!\in_array($kind, self::KINDS, true)) {
			throw new \InvalidArgumentException('Unknown kind of project setup.');
		}
		if (1 !== preg_match('/^[A-Za-z0-9._-][A-Za-z0-9._\/-]{0,199}$/D', $file) || str_contains($file, '..')) {
			throw new \InvalidArgumentException('A setup file is a relative path in the clone.');
		}
		foreach ([$setup, $start, $stop] as $command) {
			if (null !== $command && ('' === $command || mb_strlen($command) > 1000)) {
				throw new \InvalidArgumentException('A command is 1 to 1000 characters.');
			}
		}
		foreach ($packages as $package) {
			if (1 !== preg_match('/^[a-z0-9][a-z0-9+.-]{1,62}$/D', $package)) {
				throw new \InvalidArgumentException('A package is a Debian package name.');
			}
		}
	}

	/**
	 * @return array{kind: string, file: string, setup: ?string, start: ?string, stop: ?string, packages: list<string>}
	 */
	public function toArray(): array
	{
		return ['kind' => $this->kind, 'file' => $this->file, 'setup' => $this->setup, 'start' => $this->start, 'stop' => $this->stop, 'packages' => $this->packages];
	}

	/**
	 * @param array<mixed> $stored
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function fromArray(array $stored): self
	{
		$text = static fn (string $key): ?string => \is_string($stored[$key] ?? null) ? $stored[$key] : null;
		$packages = \is_array($stored['packages'] ?? null) ? array_values(array_filter($stored['packages'], \is_string(...))) : [];

		return new self((string) $text('kind'), (string) $text('file'), $text('setup'), $text('start'), $text('stop'), $packages);
	}
}
