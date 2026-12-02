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

	/** What the template holds, to start the file from; null when it has none or it was not read. */
	public ?string $templateText;

	/** The most of a template that is kept. */
	public const int MAX_TEMPLATE_BYTES = 16384;

	/** Names of files a repository leaves out on purpose: an `.env`, a local override, a token, a key. */
	private const string PRIVATE_NAME = '/^(\.env(\..+)?|\.npmrc|\.netrc|auth\.json|.+\.local(\.[a-z]+)?|.*(secret|credential)s?.*|.+\.(pem|key))$/iD';

	/**
	 * Whether a file is, by its name, one a repository does not hold: handing it over is a remedy
	 * when it is missing, where a file a build merely failed to make is not.
	 */
	public static function looksPrivate(string $path): bool
	{
		return 1 === preg_match(self::PRIVATE_NAME, basename($path));
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public function __construct(string $path, ?string $readBy = null, ?string $template = null, ?string $templateText = null)
	{
		if (null === $readBy && null === $template) {
			throw new \InvalidArgumentException('A file is needed because something reads it or a template stands for it.');
		}
		$this->path = ClonePath::clean($path);
		$this->readBy = null === $readBy ? null : ClonePath::clean($readBy);
		$this->template = null === $template ? null : ClonePath::clean($template);
		// A template is text the repository holds for everyone to read: kept only when it is text, and short.
		$this->templateText = null === $this->template || null === $templateText || \strlen($templateText) > self::MAX_TEMPLATE_BYTES || !mb_check_encoding($templateText, 'UTF-8') || str_contains($templateText, "\0") ? null : $templateText;
	}

	/**
	 * The same file with what its template holds.
	 */
	public function startingFrom(?string $templateText): self
	{
		return new self($this->path, $this->readBy, $this->template, $templateText);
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
		return new self($this->path, $this->readBy ?? $other->readBy, $this->template ?? $other->template, $this->templateText ?? $other->templateText);
	}

	/**
	 * @return array{path: string, readBy: ?string, template: ?string, templateText: ?string}
	 */
	public function toArray(): array
	{
		return ['path' => $this->path, 'readBy' => $this->readBy, 'template' => $this->template, 'templateText' => $this->templateText];
	}

	/**
	 * @param array<mixed> $stored
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function fromArray(array $stored): self
	{
		$text = static fn (string $key): ?string => \is_string($stored[$key] ?? null) ? $stored[$key] : null;

		return new self((string) $text('path'), $text('readBy'), $text('template'), $text('templateText'));
	}
}
