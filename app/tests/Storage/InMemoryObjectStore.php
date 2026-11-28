<?php

declare(strict_types=1);

namespace App\Tests\Storage;

use App\Shared\Domain\Exception\NotFound;
use App\Storage\Application\Port\Bucket;
use App\Storage\Application\Port\ObjectStore;
use App\Storage\Application\Port\StorageRefused;
use App\Storage\Application\Port\StoredObject;

/**
 * A bucket in memory, standing in for S3 in tests. `refuse` makes every call fail as a service
 * that refuses would.
 */
final class InMemoryObjectStore implements ObjectStore
{
	/** @var array<string, array{body: string, contentType: string}> by full key (prefix included) */
	public array $objects = [];

	public ?string $refuse = null;

	public function put(Bucket $bucket, string $key, string $body, string $contentType): void
	{
		$this->check();
		$this->objects[$bucket->key($key)] = ['body' => $body, 'contentType' => $contentType];
	}

	public function get(Bucket $bucket, string $key): array
	{
		$this->check();

		return $this->objects[$bucket->key($key)] ?? throw new NotFound('No such file in the bucket.');
	}

	public function delete(Bucket $bucket, string $key): void
	{
		$this->check();
		unset($this->objects[$bucket->key($key)]);
	}

	public function list(Bucket $bucket, string $folder): array
	{
		$this->check();
		$start = '' === $bucket->prefix ? 0 : \strlen($bucket->prefix) + 1;
		$found = [];
		foreach ($this->objects as $key => $object) {
			if (str_starts_with($key, $bucket->key($folder))) {
				$found[] = new StoredObject(substr($key, $start), \strlen($object['body']), new \DateTimeImmutable());
			}
		}

		return $found;
	}

	/**
	 * Keys of the stored objects, prefix included, sorted.
	 *
	 * @return list<string>
	 */
	public function keys(): array
	{
		$keys = array_keys($this->objects);
		sort($keys);

		return $keys;
	}

	private function check(): void
	{
		if (null !== $this->refuse) {
			throw StorageRefused::because($this->refuse);
		}
	}
}
