<?php

declare(strict_types=1);

namespace App\Providers\Domain\Provider;

/**
 * Providers, Domain: the aggregate for one AI provider Barney can run turns with.
 *
 * It holds a name the owner gave it (several providers can drive the same program, one per
 * account), the program's pinned version with the checksum of that release (the project image
 * refuses any other binary), how it is paid for and the credential (encrypted), when a turn last
 * found it refused (expired or revoked; until a new one is given or a turn is let in again), the
 * usage limits as
 * the provider last reported them with a turn, and what its turns cost this month and today (UTC),
 * as their program reckoned it.
 *
 * Invariants:
 * - the key never changes; the name is 1 to 60 characters and may repeat another provider's;
 * - a version always comes with its release checksum;
 * - the credential is stored only encrypted and is never part of a read model;
 * - limits are replaced as a whole by each report, never mixed from two reports;
 * - spending only grows within its month and its day, and starts again from zero in the next one.
 */
class Provider
{
	private string $key;

	private string $name;

	private string $kind;

	private ?string $credentialKind = null;

	private ?string $encryptedCredential = null;

	private ?\DateTimeImmutable $credentialRefusedAt = null;

	private ?float $weeklyUtilization = null;

	private ?\DateTimeImmutable $weeklyResetsAt = null;

	private ?float $sessionUtilization = null;

	private ?\DateTimeImmutable $sessionResetsAt = null;

	private ?\DateTimeImmutable $limitsReportedAt = null;

	/** The month (YYYY-MM, UTC) `monthSpent` counts, and the day (YYYY-MM-DD) `daySpent` counts. */
	private ?string $spentMonth = null;

	private float $monthSpent = 0.0;

	private ?string $spentDay = null;

	private float $daySpent = 0.0;

	private ?\DateTimeImmutable $spendingSince = null;

	private function __construct(
		private ProviderId $id,
		string $key,
		string $name,
		ProviderKind $kind,
		private string $version,
		private string $releaseChecksum,
		private \DateTimeImmutable $createdAt,
	) {
		$this->key = $key;
		$this->name = $name;
		$this->kind = $kind->value;
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public static function add(ProviderId $id, string $key, string $name, ProviderKind $kind, string $version, string $releaseChecksum, \DateTimeImmutable $now): self
	{
		if (1 !== preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $key)) {
			throw new \InvalidArgumentException('A provider key is 1 to 40 lowercase letters, digits and dashes, starting with a letter.');
		}
		self::checkRelease($version, $releaseChecksum);

		return new self($id, $key, self::checkName($name), $kind, $version, $releaseChecksum, $now);
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public function pin(string $version, string $releaseChecksum): void
	{
		self::checkRelease($version, $releaseChecksum);
		$this->version = $version;
		$this->releaseChecksum = $releaseChecksum;
	}

	public function setCredential(CredentialKind $kind, string $encryptedCredential): void
	{
		$this->credentialKind = $kind->value;
		$this->encryptedCredential = $encryptedCredential;
		$this->credentialRefusedAt = null;
	}

	/**
	 * A turn's program was refused by the provider with this credential (an expired or revoked
	 * token, a deleted key). Kept until a new credential is given or a turn is let in again.
	 */
	public function credentialRefused(\DateTimeImmutable $now): void
	{
		$this->credentialRefusedAt ??= $now;
	}

	/**
	 * A turn's program was let in with this credential.
	 */
	public function credentialAccepted(): void
	{
		$this->credentialRefusedAt = null;
	}

	public function reportLimits(?float $weeklyUtilization, ?\DateTimeImmutable $weeklyResetsAt, ?float $sessionUtilization, ?\DateTimeImmutable $sessionResetsAt, \DateTimeImmutable $now): void
	{
		$this->weeklyUtilization = $weeklyUtilization;
		$this->weeklyResetsAt = $weeklyResetsAt;
		$this->sessionUtilization = $sessionUtilization;
		$this->sessionResetsAt = $sessionResetsAt;
		$this->limitsReportedAt = $now;
	}

	/**
	 * Adds what one turn cost, in US dollars, to this month's and today's spending.
	 *
	 * @throws \InvalidArgumentException when the cost is negative or not a number
	 */
	public function spend(float $dollars, \DateTimeImmutable $now): void
	{
		if (!is_finite($dollars) || $dollars < 0) {
			throw new \InvalidArgumentException('A cost is a positive amount of dollars.');
		}
		$utc = $now->setTimezone(new \DateTimeZone('UTC'));
		if ($this->spentMonth !== $utc->format('Y-m')) {
			$this->spentMonth = $utc->format('Y-m');
			$this->monthSpent = 0.0;
		}
		if ($this->spentDay !== $utc->format('Y-m-d')) {
			$this->spentDay = $utc->format('Y-m-d');
			$this->daySpent = 0.0;
		}
		$this->monthSpent += $dollars;
		$this->daySpent += $dollars;
		$this->spendingSince ??= $now;
	}

	/**
	 * What its turns cost in the month (UTC) `$now` falls in.
	 */
	public function spentThisMonth(\DateTimeImmutable $now): float
	{
		return $this->spentMonth === $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m') ? $this->monthSpent : 0.0;
	}

	/**
	 * What its turns cost on the day (UTC) `$now` falls on.
	 */
	public function spentToday(\DateTimeImmutable $now): float
	{
		return $this->spentDay === $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d') ? $this->daySpent : 0.0;
	}

	/**
	 * When Barney started counting what its turns cost, or null before the first.
	 */
	public function spendingSince(): ?\DateTimeImmutable
	{
		return $this->spendingSince;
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

	public function credentialKind(): ?CredentialKind
	{
		return null === $this->credentialKind ? null : CredentialKind::from($this->credentialKind);
	}

	public function encryptedCredential(): ?string
	{
		return $this->encryptedCredential;
	}

	public function credentialRefusedAt(): ?\DateTimeImmutable
	{
		return $this->credentialRefusedAt;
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
		if (1 !== preg_match('/^\d+\.\d+\.\d+$/D', $version)) {
			throw new \InvalidArgumentException('A version is three numbers, like 2.1.289.');
		}
		if (1 !== preg_match('/^[a-f0-9]{64}$/D', $checksum)) {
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
}
