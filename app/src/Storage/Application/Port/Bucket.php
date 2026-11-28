<?php

declare(strict_types=1);

namespace App\Storage\Application\Port;

/**
 * Storage, Application: what it takes to reach the bucket, the secret included (decrypted only for
 * the call that needs it). `prefix` is the folder inside the bucket Barney's files go under ('' for
 * the bucket's top).
 */
final readonly class Bucket
{
	public function __construct(
		public ?string $endpoint,
		public string $region,
		public string $name,
		public string $accessKeyId,
		#[\SensitiveParameter]
		public string $secret,
		public bool $pathStyle,
		public string $prefix,
	) {
	}

	/**
	 * The full key of an object, under the prefix.
	 */
	public function key(string $path): string
	{
		return ('' === $this->prefix ? '' : $this->prefix.'/').ltrim($path, '/');
	}
}
