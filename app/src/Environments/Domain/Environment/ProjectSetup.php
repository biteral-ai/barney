<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: one way the repository offers to set the project up, found when it was
 * cloned (docs/decisions/2026-12-01-project-tabs.md, 2026-12-01-more-kinds.md): the kind of file
 * (a Makefile, a Taskfile, a justfile, the usual scripts, a dev container's description, a Compose
 * file, a language's own manifest), its path in the clone, and the setup, start and stop commands
 * it suggests.
 *
 * Invariants:
 * - the kind is one of KINDS, the path a relative path of letters, digits, dots, dashes,
 *   underscores and slashes;
 * - a command is null or 1 to 1000 characters.
 */
final readonly class ProjectSetup
{
	/**
	 * The kinds, in the order the project's own way wins: what its authors wrote to set it up (a
	 * task runner's targets, the usual scripts, a dev container's commands), then its Compose file,
	 * then what its language's own tool installs.
	 */
	public const array KINDS = ['make', 'task', 'just', 'scripts', 'devcontainer', 'compose', 'node', 'composer', 'python', 'ruby', 'go', 'rust', 'java', 'elixir'];

	/**
	 * @throws \InvalidArgumentException
	 */
	public function __construct(
		public string $kind,
		public string $file,
		public ?string $setup,
		public ?string $start,
		public ?string $stop,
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
	}

	/**
	 * @return array{kind: string, file: string, setup: ?string, start: ?string, stop: ?string}
	 */
	public function toArray(): array
	{
		return ['kind' => $this->kind, 'file' => $this->file, 'setup' => $this->setup, 'start' => $this->start, 'stop' => $this->stop];
	}

	/**
	 * @param array<mixed> $stored
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function fromArray(array $stored): self
	{
		$text = static fn (string $key): ?string => \is_string($stored[$key] ?? null) ? $stored[$key] : null;

		return new self((string) $text('kind'), (string) $text('file'), $text('setup'), $text('start'), $text('stop'));
	}
}
