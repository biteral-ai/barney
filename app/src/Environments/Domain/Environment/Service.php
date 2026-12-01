<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: one of a project's dev services that can be reached from outside its
 * container (docs/decisions/2026-12-01-project-tabs.md): a name, the port it listens on inside the
 * container, and how it is reached once exposed: at a port of the work host (`hostPort`, from
 * PORTS), or, when it has names (a site that picks by name), through the work host's proxy, over
 * HTTPS with its own certificates (`secure`) or plain HTTP.
 *
 * Invariants:
 * - the name is 1 to 40 lowercase letters, digits, dots, dashes and underscores;
 * - the port is 1 to 65535; a host port is within PORTS;
 * - names are lowercase DNS names of two labels or more, at most 10;
 * - a service that listens only on its container's own loopback (`local`) cannot be exposed;
 * - `found` says it came from the Compose file (found again at each clone), or was added by the
 *   owner.
 */
final readonly class Service
{
	/** The work host's ports a service without names is published on. */
	public const int FIRST_PORT = 20001;
	public const int LAST_PORT = 20999;

	/** @var list<string> */
	public array $names;

	/**
	 * @param list<string> $names
	 *
	 * @throws \InvalidArgumentException
	 */
	public function __construct(
		public string $name,
		public int $port,
		array $names = [],
		public bool $secure = true,
		public bool $exposed = false,
		public bool $found = false,
		public bool $local = false,
		public ?int $hostPort = null,
	) {
		if (1 !== preg_match('/^[a-z0-9][a-z0-9._-]{0,39}$/D', $name)) {
			throw new \InvalidArgumentException('A service\'s name is 1 to 40 lowercase letters, digits, dots, dashes and underscores.');
		}
		if ($port < 1 || $port > 65535) {
			throw new \InvalidArgumentException('A port is 1 to 65535.');
		}
		if (null !== $hostPort && ($hostPort < self::FIRST_PORT || $hostPort > self::LAST_PORT)) {
			throw new \InvalidArgumentException('A host port is '.self::FIRST_PORT.' to '.self::LAST_PORT.'.');
		}
		$clean = [];
		foreach ($names as $each) {
			$each = strtolower(trim($each));
			if (1 !== preg_match('/^(?=.{4,253}$)[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/D', $each)) {
				throw new \InvalidArgumentException('"'.$each.'" is not a name a site answers to.');
			}
			$clean[$each] = $each;
		}
		if (\count($clean) > 10) {
			throw new \InvalidArgumentException('A service answers to at most 10 names.');
		}
		if ($local && $exposed) {
			throw new \InvalidArgumentException('The service "'.$name.'" listens only inside its container.');
		}
		$this->names = array_values($clean);
	}

	/** What tells it apart from the others: its name and its port. */
	public function key(): string
	{
		return $this->name.':'.$this->port;
	}

	/**
	 * The same service with the owner's choices: exposed or not, its names, HTTPS or not. The host
	 * port is kept while it is exposed without names, and given back otherwise.
	 *
	 * @param list<string> $names
	 *
	 * @throws \InvalidArgumentException
	 */
	public function chosen(bool $exposed, array $names, bool $secure): self
	{
		$byPort = $exposed && [] === $names;

		return new self($this->name, $this->port, $names, $secure, $exposed, $this->found, $this->local, $byPort ? $this->hostPort : null);
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public function onHostPort(int $hostPort): self
	{
		return new self($this->name, $this->port, $this->names, $this->secure, $this->exposed, $this->found, $this->local, $hostPort);
	}

	/**
	 * What the work host's proxy routes to it, one entry per name: `https name` or `http name`.
	 *
	 * @return list<string>
	 */
	public function routes(): array
	{
		return array_map(fn (string $name): string => ($this->secure ? 'https ' : 'http ').$name, $this->names);
	}

	/**
	 * Whether it is reached at a port of the work host (exposed, without names).
	 */
	public function byPort(): bool
	{
		return $this->exposed && [] === $this->names;
	}

	/**
	 * @return array{name: string, port: int, names: list<string>, secure: bool, exposed: bool, found: bool, local: bool, hostPort: ?int}
	 */
	public function toArray(): array
	{
		return ['name' => $this->name, 'port' => $this->port, 'names' => $this->names, 'secure' => $this->secure, 'exposed' => $this->exposed, 'found' => $this->found, 'local' => $this->local, 'hostPort' => $this->hostPort];
	}

	/**
	 * @param array<mixed> $stored
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function fromArray(array $stored): self
	{
		$names = \is_array($stored['names'] ?? null) ? array_values(array_filter($stored['names'], \is_string(...))) : [];

		return new self(
			\is_string($stored['name'] ?? null) ? $stored['name'] : '',
			\is_int($stored['port'] ?? null) ? $stored['port'] : 0,
			$names,
			true === ($stored['secure'] ?? true),
			true === ($stored['exposed'] ?? null),
			true === ($stored['found'] ?? null),
			true === ($stored['local'] ?? null),
			\is_int($stored['hostPort'] ?? null) ? $stored['hostPort'] : null,
		);
	}
}
