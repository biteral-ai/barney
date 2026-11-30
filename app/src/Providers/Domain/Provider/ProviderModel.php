<?php

declare(strict_types=1);

namespace App\Providers\Domain\Provider;

/**
 * Providers, Domain: one model a provider's account offers, as its listing gave it when the
 * credential was last checked (docs/decisions/2026-11-30-providers-from-the-project.md).
 *
 * Invariants:
 * - the id is the provider's name for the model, made only of lowercase letters, digits, dots,
 *   dashes and slashes, starting with a letter or digit: it reaches the program's command line;
 * - the name is 1 to 80 characters;
 * - `current` marks the newest model of its family, the ones the message box shows first;
 * - the context window, the longest answer (`maxOutput`), image input and effort levels are null
 *   when the listing does not say.
 */
final readonly class ProviderModel
{
	public string $id;

	public string $name;

	/**
	 * @param list<string>|null $effortLevels the levels the model accepts, as the program names
	 *                                        them, lowest first (empty: none; null: not said)
	 *
	 * @throws \InvalidArgumentException
	 */
	public function __construct(
		string $id,
		string $name,
		public bool $current,
		public ?int $contextWindow = null,
		public ?bool $images = null,
		public ?array $effortLevels = null,
		public ?int $maxOutput = null,
	) {
		if (1 !== preg_match('/^[a-z0-9][a-z0-9.\/-]{0,99}$/D', $id)) {
			throw new \InvalidArgumentException('A model\'s id is 1 to 100 lowercase letters, digits, dots, dashes and slashes.');
		}
		$name = trim((string) preg_replace('/\s+/u', ' ', $name));
		if ('' === $name || mb_strlen($name) > 80) {
			throw new \InvalidArgumentException('A model\'s name is 1 to 80 characters.');
		}
		if ((null !== $contextWindow && $contextWindow < 1) || (null !== $maxOutput && $maxOutput < 1)) {
			throw new \InvalidArgumentException('A context window or an output limit is a positive number of tokens.');
		}
		$this->id = $id;
		$this->name = $name;
	}

	/**
	 * As the provider stores it.
	 *
	 * @return array{id: string, name: string, current: bool, contextWindow: int|null, images: bool|null, effortLevels: list<string>|null, maxOutput: int|null}
	 */
	public function toArray(): array
	{
		return ['id' => $this->id, 'name' => $this->name, 'current' => $this->current, 'contextWindow' => $this->contextWindow, 'images' => $this->images, 'effortLevels' => $this->effortLevels, 'maxOutput' => $this->maxOutput];
	}

	/**
	 * Back from what the provider stored (toArray()).
	 *
	 * @param array<mixed> $stored
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function fromArray(array $stored): self
	{
		$levels = $stored['effortLevels'] ?? null;

		return new self(
			\is_string($stored['id'] ?? null) ? $stored['id'] : '',
			\is_string($stored['name'] ?? null) ? $stored['name'] : '',
			true === ($stored['current'] ?? null),
			\is_int($stored['contextWindow'] ?? null) ? $stored['contextWindow'] : null,
			\is_bool($stored['images'] ?? null) ? $stored['images'] : null,
			\is_array($levels) ? array_values(array_filter($levels, \is_string(...))) : null,
			\is_int($stored['maxOutput'] ?? null) ? $stored['maxOutput'] : null,
		);
	}
}
