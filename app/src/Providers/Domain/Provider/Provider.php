<?php

declare(strict_types=1);

namespace App\Providers\Domain\Provider;

/**
 * Providers, Domain: the aggregate for one AI provider Barney can run turns with.
 *
 * It holds a name the owner gave it (several providers can drive the same program, one per
 * account), the program's pinned version with the checksum of that release (the project image
 * refuses any other binary), how it is paid for and the credential (encrypted), an optional model,
 * and the usage limits as the provider last reported them with a turn.
 *
 * Invariants:
 * - the key never changes; the name is 1 to 60 characters and may repeat another provider's;
 * - a version always comes with its release checksum;
 * - the credential is stored only encrypted and is never part of a read model;
 * - limits are replaced as a whole by each report, never mixed from two reports.
 */
class Provider
{
	private string $key;

	private string $name;

	private string $kind;

	private ?string $credentialKind = null;

	private ?string $encryptedCredential = null;

	private ?float $weeklyUtilization = null;

	private ?\DateTimeImmutable $weeklyResetsAt = null;

	private ?float $sessionUtilization = null;

	private ?\DateTimeImmutable $sessionResetsAt = null;

	private ?\DateTimeImmutable $limitsReportedAt = null;

	private function __construct(
		private ProviderId $id,
		string $key,
		string $name,
		ProviderKind $kind,
		private string $version,
		private string $releaseChecksum,
		private ?string $model,
		private \DateTimeImmutable $createdAt,
	) {
		$this->key = $key;
		$this->name = $name;
		$this->kind = $kind->value;
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public static function add(ProviderId $id, string $key, string $name, ProviderKind $kind, string $version, string $releaseChecksum, ?string $model, \DateTimeImmutable $now): self
	{
		if (1 !== preg_match('/^[a-z][a-z0-9-]{0,39}$/', $key)) {
			throw new \InvalidArgumentException('A provider key is 1 to 40 lowercase letters, digits and dashes, starting with a letter.');
		}
		self::checkRelease($version, $releaseChecksum);

		return new self($id, $key, self::checkName($name), $kind, $version, $releaseChecksum, self::checkModel($model), $now);
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public function pin(string $version, string $releaseChecksum, ?string $model): void
	{
		self::checkRelease($version, $releaseChecksum);
		$this->version = $version;
		$this->releaseChecksum = $releaseChecksum;
		$this->model = self::checkModel($model);
	}

	public function setCredential(CredentialKind $kind, string $encryptedCredential): void
	{
		$this->credentialKind = $kind->value;
		$this->encryptedCredential = $encryptedCredential;
	}

	public function reportLimits(?float $weeklyUtilization, ?\DateTimeImmutable $weeklyResetsAt, ?float $sessionUtilization, ?\DateTimeImmutable $sessionResetsAt, \DateTimeImmutable $now): void
	{
		$this->weeklyUtilization = $weeklyUtilization;
		$this->weeklyResetsAt = $weeklyResetsAt;
		$this->sessionUtilization = $sessionUtilization;
		$this->sessionResetsAt = $sessionResetsAt;
		$this->limitsReportedAt = $now;
	}

	public function id(): ProviderId
	{
		return $this->id;
	}

	public function key(): string
	{
		return $this->key;
	}

	public function name(): string
	{
		return $this->name;
	}

	public function kind(): ProviderKind
	{
		return ProviderKind::from($this->kind);
	}

	public function version(): string
	{
		return $this->version;
	}

	public function releaseChecksum(): string
	{
		return $this->releaseChecksum;
	}

	public function model(): ?string
	{
		return $this->model;
	}

	public function credentialKind(): ?CredentialKind
	{
		return null === $this->credentialKind ? null : CredentialKind::from($this->credentialKind);
	}

	public function encryptedCredential(): ?string
	{
		return $this->encryptedCredential;
	}

	public function weeklyUtilization(): ?float
	{
		return $this->weeklyUtilization;
	}

	public function weeklyResetsAt(): ?\DateTimeImmutable
	{
		return $this->weeklyResetsAt;
	}

	public function sessionUtilization(): ?float
	{
		return $this->sessionUtilization;
	}

	public function sessionResetsAt(): ?\DateTimeImmutable
	{
		return $this->sessionResetsAt;
	}

	public function limitsReportedAt(): ?\DateTimeImmutable
	{
		return $this->limitsReportedAt;
	}

	public function createdAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}

	private static function checkRelease(string $version, string $checksum): void
	{
		if (1 !== preg_match('/^\d+\.\d+\.\d+$/', $version)) {
			throw new \InvalidArgumentException('A version is three numbers, like 2.1.289.');
		}
		if (1 !== preg_match('/^[a-f0-9]{64}$/', $checksum)) {
			throw new \InvalidArgumentException('A release checksum is a SHA-256 in hexadecimal.');
		}
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	private static function checkName(string $name): string
	{
		$name = trim((string) preg_replace('/\s+/u', ' ', $name));
		if ('' === $name || mb_strlen($name) > 60) {
			throw new \InvalidArgumentException('A provider\'s name is 1 to 60 characters.');
		}

		return $name;
	}

	private static function checkModel(?string $model): ?string
	{
		$model = null === $model ? null : trim($model);
		if (null !== $model && '' !== $model && 1 !== preg_match('/^[a-z0-9][a-z0-9.-]{0,63}$/', $model)) {
			throw new \InvalidArgumentException('A model is a name like claude-opus-5-5.');
		}

		return '' === $model ? null : $model;
	}
}
