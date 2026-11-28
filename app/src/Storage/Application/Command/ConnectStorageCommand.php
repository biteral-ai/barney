<?php

declare(strict_types=1);

namespace App\Storage\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Storage, Application: connects the installation to a bucket, or changes the connection. `service`
 * is a StorageService value; what it needs is filled and the rest ignored (Amazon S3: `region`;
 * Cloudflare R2: `account`; Backblaze B2: `region`; another: `endpoint`, `region`, `pathStyle`).
 * Barney first writes, reads and removes a small file there; only a bucket that passes is saved.
 * An empty `secret` keeps the one already stored, but only for the same service.
 */
final readonly class ConnectStorageCommand implements Command
{
	public function __construct(
		public string $service,
		public ?string $endpoint,
		public string $region,
		public string $account,
		public string $bucket,
		public string $accessKeyId,
		#[\SensitiveParameter]
		public string $secret,
		public bool $pathStyle,
		public string $prefix,
	) {
	}
}
