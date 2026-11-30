<?php

declare(strict_types=1);

namespace App\Hosts\Domain\Host;

/**
 * Hosts, Domain: the aggregate for one work host, a machine whose Docker Barney drives over SSH to
 * run the projects' environments.
 *
 * Barney makes a key pair for each host and keeps the private half encrypted. On the host, the
 * public half is allowed one thing only, `docker system dial-stdio` (authorizedKeysLine): it can
 * talk to Docker and cannot open a shell or forward anything. Using a host's Docker still equals
 * root on that host, which is why a work host should hold nothing but projects.
 *
 * Invariants:
 * - the key never changes;
 * - the host's own SSH key is trusted once (pinHostKey), by the owner after comparing its
 *   fingerprint; Barney never connects to a host whose key is not pinned, and never re-pins;
 * - the last check is replaced by each new one, which also ends a check under way.
 *
 * Its picture, when it has one, is a file Barney named in the installation's bucket (Storage's
 * `host-images` folder), shown beside its name to tell hosts apart at a glance.
 */
class Host
{
	public const string ALLOWED_COMMAND = 'docker system dial-stdio';

	private string $key;

	private ?string $pinnedHostKey = null;

	private ?string $pinnedFingerprint = null;

	private ?\DateTimeImmutable $lastCheckAt = null;

	private ?bool $lastCheckOk = null;

	private ?string $lastCheckReport = null;

	/** When a check was queued, until it ends (recordCheck). */
	private ?\DateTimeImmutable $checkingSince = null;

	private ?string $image = null;

	private function __construct(
		private HostId $id,
		HostKey $key,
		private string $name,
		private string $address,
		private int $port,
		private string $user,
		private string $encryptedPrivateKey,
		private string $publicKey,
		private \DateTimeImmutable $createdAt,
	) {
		$this->key = $key->value;
	}

	/**
	 * @throws \InvalidArgumentException when the name, address, port, user or public key is not valid
	 */
	public static function register(
		HostId $id,
		HostKey $key,
		string $name,
		string $address,
		int $port,
		string $user,
		string $encryptedPrivateKey,
		string $publicKey,
		\DateTimeImmutable $now,
	): self {
		$name = trim($name);
		if ('' === $name || mb_strlen($name) > 100) {
			throw new \InvalidArgumentException('A host needs a name of 1 to 100 characters.');
		}
		if (1 !== preg_match('/^[A-Za-z0-9]([A-Za-z0-9.-]{0,252}[A-Za-z0-9])?$|^[0-9a-fA-F:]{2,39}$/D', $address)) {
			throw new \InvalidArgumentException('The address must be a host name or an IP address.');
		}
		if ($port < 1 || $port > 65535) {
			throw new \InvalidArgumentException('The port must be between 1 and 65535.');
		}
		if (1 !== preg_match('/^[a-z_][a-z0-9_-]{0,31}$/D', $user)) {
			throw new \InvalidArgumentException('The user must be a unix user name.');
		}
		if (1 !== preg_match('/^ssh-ed25519 [A-Za-z0-9+\/]+=*$/D', $publicKey)) {
			throw new \InvalidArgumentException('The public key must be an ed25519 key in OpenSSH form.');
		}

		return new self($id, $key, $name, $address, $port, $user, $encryptedPrivateKey, $publicKey, $now);
	}

	/**
	 * Trusts the host's own SSH key (type and key, as in a known_hosts line) with the fingerprint
	 * the owner compared.
	 *
	 * @throws HostKeyAlreadyPinned
	 * @throws \InvalidArgumentException when the line is not one SSH host key
	 */
	public function pinHostKey(string $hostKey, string $fingerprint): void
	{
		if (null !== $this->pinnedHostKey) {
			throw HostKeyAlreadyPinned::of($this->key());
		}
		$hostKey = trim($hostKey);
		if (1 !== preg_match('/^(ssh-ed25519|ecdsa-sha2-nistp256|ssh-rsa) [A-Za-z0-9+\/]+=*$/D', $hostKey)) {
			throw new \InvalidArgumentException('That is not one SSH host key.');
		}
		if (1 !== preg_match('/^SHA256:[A-Za-z0-9+\/]{43}$/D', $fingerprint)) {
			throw new \InvalidArgumentException('That is not an SSH key fingerprint.');
		}
		$this->pinnedHostKey = $hostKey;
		$this->pinnedFingerprint = $fingerprint;
	}

	/**
	 * A check is queued; the last one's result stays until it ends.
	 */
	public function checkQueued(\DateTimeImmutable $now): void
	{
		$this->checkingSince = $now;
	}

	public function checkingSince(): ?\DateTimeImmutable
	{
		return $this->checkingSince;
	}

	public function recordCheck(bool $ok, string $report, \DateTimeImmutable $now): void
	{
		$this->checkingSince = null;
		$this->lastCheckOk = $ok;
		$this->lastCheckReport = mb_substr($report, 0, 2000);
		$this->lastCheckAt = $now;
	}

	/**
	 * The host's picture is now this file of the bucket's `host-images` folder (null: none).
	 */
	public function showImage(?string $file): void
	{
		$this->image = $file;
	}

	public function image(): ?string
	{
		return $this->image;
	}

	/**
	 * The line for the `authorized_keys` of the host's user: this key may only talk to Docker.
	 */
	public function authorizedKeysLine(): string
	{
		return 'restrict,command="'.self::ALLOWED_COMMAND.'" '.$this->publicKey.' barney@'.$this->key;
	}

	public function id(): HostId
	{
		return $this->id;
	}

	public function key(): HostKey
	{
		return HostKey::fromString($this->key);
	}

	public function name(): string
	{
		return $this->name;
	}

	public function address(): string
	{
		return $this->address;
	}

	public function port(): int
	{
		return $this->port;
	}

	public function user(): string
	{
		return $this->user;
	}

	public function encryptedPrivateKey(): string
	{
		return $this->encryptedPrivateKey;
	}

	public function publicKey(): string
	{
		return $this->publicKey;
	}

	public function pinnedHostKey(): ?string
	{
		return $this->pinnedHostKey;
	}

	public function pinnedFingerprint(): ?string
	{
		return $this->pinnedFingerprint;
	}

	public function lastCheckAt(): ?\DateTimeImmutable
	{
		return $this->lastCheckAt;
	}

	public function lastCheckOk(): ?bool
	{
		return $this->lastCheckOk;
	}

	public function lastCheckReport(): ?string
	{
		return $this->lastCheckReport;
	}

	public function createdAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}
}
