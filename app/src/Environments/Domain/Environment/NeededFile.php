<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: a file the clone does not hold that the project needs, found when it was
 * cloned or fetched (docs/decisions/2026-12-01-private-files.md): one its Compose file reads
 * (`env_file`, required), named with that file (`readBy`), or one with a template in the
 * repository (`app/.env.example` for `app/.env`), named with the template (`template`).
 *
 * Invariants: every path is a ClonePath; it is read by a Compose file, has a template, or both.
 */
final readonly class NeededFile
{
	public string $path;

	public ?string $readBy;

	public ?string $template;

	/**
	 * @throws \InvalidArgumentException
	 */
	public function __construct(string $path, ?string $readBy = null, ?string $template = null)
	{
		if (null === $readBy && null === $template) {
			throw new \InvalidArgumentException('A file is needed because something reads it or a template stands for it.');
		}
		$this->path = ClonePath::clean($path);
		$this->readBy = null === $readBy ? null : ClonePath::clean($readBy);
		$this->template = null === $template ? null : ClonePath::clean($template);
	}

	/**
	 * Whether the project cannot run without it: its Compose file reads it.
	 */
	public function required(): bool
	{
		return null !== $this->readBy;
	}

	/**
	 * The same file, also standing for `$other`'s reason (a file both read and templated).
	 *
	 * @throws \InvalidArgumentException
	 */
	public function with(self $other): self
	{
		return new self($this->path, $this->readBy ?? $other->readBy, $this->template ?? $other->template);
	}

	/**
	 * @return array{path: string, readBy: ?string, template: ?string}
	 */
	public function toArray(): array
	{
		return ['path' => $this->path, 'readBy' => $this->readBy, 'template' => $this->template];
	}

	/**
	 * @param array<mixed> $stored
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function fromArray(array $stored): self
	{
		$text = static fn (string $key): ?string => \is_string($stored[$key] ?? null) ? $stored[$key] : null;

		return new self((string) $text('path'), $text('readBy'), $text('template'));
	}
}
