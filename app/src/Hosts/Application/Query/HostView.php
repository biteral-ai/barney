<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

/**
 * Hosts, Application read model: a work host as other contexts and the screens see it. Never
 * carries the private key. `image` is the name of its picture in the bucket's `host-images`
 * folder, or null. `checkingSince`: a check queued and not ended yet.
 */
final readonly class HostView
{
	public function __construct(
		public string $id,
		public string $key,
		public string $name,
		public string $address,
		public int $port,
		public string $user,
		public string $authorizedKeysLine,
		public ?string $trustedFingerprint,
		public ?\DateTimeImmutable $lastCheckAt,
		public ?bool $lastCheckOk,
		public ?string $lastCheckReport,
		public ?string $image = null,
		public ?\DateTimeImmutable $checkingSince = null,
	) {
	}
}
