<?php

declare(strict_types=1);

namespace App\Storage\Application\Query;

/**
 * Storage, Application read model: the connected bucket, or none (`connected` false): its service
 * (a StorageService value), and for Cloudflare R2 the account ID read back from its address. Never
 * holds the secret.
 */
final readonly class StorageStatusView
{
	public function __construct(
		public bool $connected,
		public ?string $service = null,
		public ?string $account = null,
		public ?string $endpoint = null,
		public ?string $region = null,
		public ?string $bucket = null,
		public ?string $accessKeyId = null,
		public bool $pathStyle = false,
		public string $prefix = '',
		public ?\DateTimeImmutable $checkedAt = null,
	) {
	}
}
