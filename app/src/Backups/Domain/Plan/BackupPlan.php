<?php

declare(strict_types=1);

namespace App\Backups\Domain\Plan;

/**
 * Backups, Domain: how the installation is backed up into its bucket, and how the last backup
 * went. There is one; it starts as daily, keeping the last 7, and off.
 *
 * Invariants:
 * - backups can only be on once a passphrase is set: every backup carries the installation's key
 *   encrypted with it (`protectedKey`), the only way a backup can be restored, on this server or a
 *   new one. The passphrase itself is never kept;
 * - `keep` is how many of the newest backups stay in the bucket (1 to 365), or null to keep all;
 * - a backup is due when backups are on and the frequency's interval has passed since the last one
 *   started (or none ever did); after one that failed, an hour is enough.
 */
class BackupPlan
{
	public const string ID = 'installation';

	private string $id = self::ID;

	private bool $enabled = false;

	private string $frequency;

	private ?int $keep = 7;

	private ?string $protectedKey = null;

	private ?\DateTimeImmutable $lastStartedAt = null;

	private ?bool $lastSucceeded = null;

	private ?string $lastReport = null;

	private ?string $lastBackup = null;

	private function __construct()
	{
		$this->frequency = Frequency::Daily->value;
	}

	public static function default(): self
	{
		return new self();
	}

	/**
	 * @throws \InvalidArgumentException when `keep` is out of range, or backups are turned on
	 *                                   without a passphrase
	 */
	public function plan(bool $enabled, Frequency $frequency, ?int $keep): void
	{
		if (null !== $keep && ($keep < 1 || $keep > 365)) {
			throw new \InvalidArgumentException('Keep between 1 and 365 backups, or all of them.');
		}
		if ($enabled && null === $this->protectedKey) {
			throw new \InvalidArgumentException('Set the backups passphrase first: a backup cannot be restored without it.');
		}
		$this->enabled = $enabled;
		$this->frequency = $frequency->value;
		$this->keep = $keep;
	}

	/**
	 * The installation's key, encrypted with a new passphrase. Backups made from now on carry it.
	 */
	public function protect(string $protectedKey): void
	{
		$this->protectedKey = $protectedKey;
	}

	public function isDue(\DateTimeImmutable $now): bool
	{
		if (!$this->enabled || null === $this->lastStartedAt) {
			return $this->enabled;
		}
		$wait = $this->frequency()->interval();
		if (false === $this->lastSucceeded && Frequency::Hourly !== $this->frequency()) {
			$wait = new \DateInterval('PT1H');
		}

		return $now >= $this->lastStartedAt->add($wait);
	}

	public function started(\DateTimeImmutable $now): void
	{
		$this->lastStartedAt = $now;
	}

	public function succeeded(string $backup, string $report): void
	{
		$this->lastSucceeded = true;
		$this->lastBackup = $backup;
		$this->lastReport = mb_substr($report, 0, 2000);
	}

	public function failed(string $why): void
	{
		$this->lastSucceeded = false;
		$this->lastReport = mb_substr($why, 0, 2000);
	}

	public function isEnabled(): bool
	{
		return $this->enabled;
	}

	public function frequency(): Frequency
	{
		return Frequency::from($this->frequency);
	}

	public function keep(): ?int
	{
		return $this->keep;
	}

	public function protectedKey(): ?string
	{
		return $this->protectedKey;
	}

	public function lastStartedAt(): ?\DateTimeImmutable
	{
		return $this->lastStartedAt;
	}

	public function lastSucceeded(): ?bool
	{
		return $this->lastSucceeded;
	}

	public function lastReport(): ?string
	{
		return $this->lastReport;
	}

	public function lastBackup(): ?string
	{
		return $this->lastBackup;
	}
}
