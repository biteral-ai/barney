<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: a server's own SSH key, as known_hosts keeps it (its type and the key),
 * with the fingerprint people compare (SHA256, as `ssh-keygen -l` prints it), worked out here
 * from the key itself.
 *
 * Invariants: the type is one OpenSSH offers for a host; the key is base64 that decodes to a key
 * naming that same type.
 */
final readonly class HostKey implements \Stringable
{
	public const array TYPES = ['ssh-ed25519', 'ecdsa-sha2-nistp256', 'ecdsa-sha2-nistp384', 'ecdsa-sha2-nistp521', 'ssh-rsa'];

	/**
	 * @throws \InvalidArgumentException
	 */
	public function __construct(
		public string $type,
		public string $key,
	) {
		if (!\in_array($type, self::TYPES, true) || 1 !== preg_match('/^[A-Za-z0-9+\/]{20,1400}={0,2}$/D', $key)) {
			throw new \InvalidArgumentException('That is not a server\'s SSH key.');
		}
		// The key's own bytes start with its type, length-prefixed: a key under another type's name is refused.
		$bytes = base64_decode($key, true);
		$length = false === $bytes || \strlen($bytes) < 4 ? false : unpack('N', $bytes);
		if (false === $bytes || false === $length || ($length[1] ?? null) !== \strlen($type) || substr($bytes, 4, \strlen($type)) !== $type) {
			throw new \InvalidArgumentException('That is not a server\'s SSH key.');
		}
	}

	/**
	 * `type key`, as a known_hosts line has it after the server's name.
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function fromString(string $line): self
	{
		$parts = explode(' ', trim($line));
		if (2 !== \count($parts)) {
			throw new \InvalidArgumentException('That is not a server\'s SSH key.');
		}

		return new self($parts[0], $parts[1]);
	}

	public function fingerprint(): string
	{
		return 'SHA256:'.rtrim(base64_encode(hash('sha256', (string) base64_decode($this->key, true), true)), '=');
	}

	public function __toString(): string
	{
		return $this->type.' '.$this->key;
	}
}
