<?php

declare(strict_types=1);

namespace App\Hosts\Domain\Host;

/**
 * Hosts, Domain: the short name a work host is known by (`sarge`): on the command line, in the
 * SSH settings Barney writes (`barney-host-<key>`) and in the names of what Barney creates there. It
 * never changes, for those reasons.
 */
final readonly class HostKey implements \Stringable
{
	private function __construct(public string $value)
	{
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public static function fromString(string $value): self
	{
		if (1 !== preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $value)) {
			throw new \InvalidArgumentException('A host key is 1 to 40 lowercase letters, digits and dashes, starting with a letter.');
		}

		return new self($value);
	}

	public function __toString(): string
	{
		return $this->value;
	}
}
