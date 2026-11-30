<?php

declare(strict_types=1);

namespace App\Storage\Domain\Connection;

/**
 * Storage, Domain: which service holds the bucket. Each asks for what identifies a bucket there and
 * Barney works out the rest of the address:
 * - Amazon S3: the region; AWS's own address, virtual-hosted;
 * - Cloudflare R2: the account ID; https://<account>.r2.cloudflarestorage.com, region "auto";
 * - Backblaze B2: the region (us-west-004); https://s3.<region>.backblazeb2.com;
 * - another service that speaks S3 (MinIO, Wasabi...): the address, the region and the addressing,
 *   as the person gives them.
 * Services other than AWS are addressed by path (the bucket after the host), which all of them take.
 */
enum StorageService: string
{
	case AmazonS3 = 'amazon-s3';
	case CloudflareR2 = 'cloudflare-r2';
	case BackblazeB2 = 'backblaze-b2';
	case Other = 'other';

	private const string R2_HOST = '.r2.cloudflarestorage.com';

	/**
	 * The full address of a bucket in this service, from what its form asks for.
	 *
	 * @return array{endpoint: ?string, region: string, pathStyle: bool}
	 *
	 * @throws \InvalidArgumentException when what identifies the bucket here is missing or malformed
	 */
	public function address(?string $endpoint, string $region, string $account, bool $pathStyle): array
	{
		return match ($this) {
			self::AmazonS3 => ['endpoint' => null, 'region' => $region, 'pathStyle' => false],
			self::CloudflareR2 => ['endpoint' => 'https://'.self::r2Account($account).self::R2_HOST, 'region' => 'auto', 'pathStyle' => true],
			self::BackblazeB2 => ['endpoint' => 'https://s3.'.self::b2Region($region).'.backblazeb2.com', 'region' => trim($region), 'pathStyle' => true],
			self::Other => ['endpoint' => self::otherEndpoint($endpoint), 'region' => $region, 'pathStyle' => $pathStyle],
		};
	}

	/**
	 * The Cloudflare account ID in an R2 address Barney made, so its form can show it again.
	 */
	public function accountIn(?string $endpoint): ?string
	{
		if (self::CloudflareR2 !== $this || null === $endpoint || 1 !== preg_match('#^https://([0-9a-f]{32})'.preg_quote(self::R2_HOST, '#').'$#D', $endpoint, $match)) {
			return null;
		}

		return $match[1];
	}

	private static function r2Account(string $account): string
	{
		$account = strtolower(trim($account));
		if (1 !== preg_match('/^[0-9a-f]{32}$/D', $account)) {
			throw new \InvalidArgumentException('The Cloudflare account ID is 32 letters and digits, shown in the R2 page of the Cloudflare dashboard.');
		}

		return $account;
	}

	private static function b2Region(string $region): string
	{
		$region = trim($region);
		if (1 !== preg_match('/^[a-z]{2}-[a-z]+-\d{3}$/D', $region)) {
			throw new \InvalidArgumentException('The Backblaze region is like us-west-004, as in the bucket\'s S3 endpoint.');
		}

		return $region;
	}

	private static function otherEndpoint(?string $endpoint): string
	{
		$endpoint = trim((string) $endpoint);
		if ('' === $endpoint) {
			throw new \InvalidArgumentException('The service\'s address is needed, like https://s3.example.com.');
		}

		return $endpoint;
	}
}
