<?php

declare(strict_types=1);

namespace App\Storage\Domain\Connection;

/**
 * Storage, Domain: the installation's one bucket, in Amazon S3 or a service that speaks its
 * protocol (StorageService: Cloudflare R2, Backblaze B2 or another, such as MinIO or Wasabi). Barney keeps its files there, each kind in its
 * own folder (Folder), under an optional prefix so one bucket can be shared.
 *
 * Invariants:
 * - there is at most one; it is only saved once Barney could write, read and remove a file in it;
 * - the endpoint, when given, is an http or https address (none means AWS itself);
 * - the bucket name follows S3's rules (3 to 63 lowercase letters, digits, dots and dashes);
 * - the secret is stored encrypted (Shared's Secrets), never shown back;
 * - the prefix, when given, is folder names without leading or trailing slashes.
 */
class StorageConnection
{
	public const string ID = 'installation';

	private string $id = self::ID;

	private function __construct(
		private StorageService $service,
		private ?string $endpoint,
		private string $region,
		private string $bucket,
		private string $accessKeyId,
		private string $encryptedSecret,
		private bool $pathStyle,
		private string $prefix,
		private \DateTimeImmutable $checkedAt,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when a field is not valid
	 */
	public static function connect(StorageService $service, ?string $endpoint, string $region, string $bucket, string $accessKeyId, string $encryptedSecret, bool $pathStyle, string $prefix, \DateTimeImmutable $now): self
	{
		[$endpoint, $region, $bucket, $accessKeyId, $prefix] = self::valid($endpoint, $region, $bucket, $accessKeyId, $prefix);
		if ('' === $encryptedSecret) {
			throw new \InvalidArgumentException('The secret access key is needed.');
		}

		return new self($service, $endpoint, $region, $bucket, $accessKeyId, $encryptedSecret, $pathStyle, $prefix, $now);
	}

	/**
	 * Changes the connection to another one that was just checked.
	 *
	 * @throws \InvalidArgumentException when a field is not valid
	 */
	public function change(StorageService $service, ?string $endpoint, string $region, string $bucket, string $accessKeyId, string $encryptedSecret, bool $pathStyle, string $prefix, \DateTimeImmutable $now): void
	{
		[$this->endpoint, $this->region, $this->bucket, $this->accessKeyId, $this->prefix] = self::valid($endpoint, $region, $bucket, $accessKeyId, $prefix);
		if ('' !== $encryptedSecret) {
			$this->encryptedSecret = $encryptedSecret;
		}
		$this->service = $service;
		$this->pathStyle = $pathStyle;
		$this->checkedAt = $now;
	}

	/**
	 * @return array{0: ?string, 1: string, 2: string, 3: string, 4: string}
	 */
	public static function valid(?string $endpoint, string $region, string $bucket, string $accessKeyId, string $prefix): array
	{
		$endpoint = null === $endpoint ? null : rtrim(trim($endpoint), '/');
		if ('' === $endpoint) {
			$endpoint = null;
		}
		if (null !== $endpoint && 1 !== preg_match('#^https?://[^\s/]+(:\d+)?$#D', $endpoint)) {
			throw new \InvalidArgumentException('The endpoint must be an address like https://s3.example.com (or empty for AWS).');
		}
		$region = trim($region);
		if (1 !== preg_match('/^[a-z0-9-]{1,40}$/D', $region)) {
			throw new \InvalidArgumentException('The region must be like us-east-1 (or "auto" for services that ask for it).');
		}
		$bucket = trim($bucket);
		if (1 !== preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/D', $bucket)) {
			throw new \InvalidArgumentException('The bucket name must be 3 to 63 lowercase letters, digits, dots and dashes.');
		}
		$accessKeyId = trim($accessKeyId);
		if ('' === $accessKeyId || mb_strlen($accessKeyId) > 200) {
			throw new \InvalidArgumentException('The access key ID is needed.');
		}
		$prefix = trim($prefix, " \t/");
		if ('' !== $prefix && 1 !== preg_match('#^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$#D', $prefix)) {
			throw new \InvalidArgumentException('The folder in the bucket may only hold letters, digits, dots, dashes, underscores and slashes between names.');
		}

		return [$endpoint, $region, $bucket, $accessKeyId, $prefix];
	}

	public function service(): StorageService
	{
		return $this->service;
	}

	public function endpoint(): ?string
	{
		return $this->endpoint;
	}

	public function region(): string
	{
		return $this->region;
	}

	public function bucket(): string
	{
		return $this->bucket;
	}

	public function accessKeyId(): string
	{
		return $this->accessKeyId;
	}

	public function encryptedSecret(): string
	{
		return $this->encryptedSecret;
	}

	public function isPathStyle(): bool
	{
		return $this->pathStyle;
	}

	public function prefix(): string
	{
		return $this->prefix;
	}

	public function checkedAt(): \DateTimeImmutable
	{
		return $this->checkedAt;
	}
}
