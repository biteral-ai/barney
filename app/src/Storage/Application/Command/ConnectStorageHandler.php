<?php

declare(strict_types=1);

namespace App\Storage\Application\Command;

use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Port\Secrets;
use App\Shared\Domain\Time\Clock;
use App\Storage\Application\Port\Bucket;
use App\Storage\Application\Port\ObjectStore;
use App\Storage\Application\Port\StorageRefused;
use App\Storage\Domain\Connection\StorageConnection;
use App\Storage\Domain\Connection\StorageConnectionRepository;
use App\Storage\Domain\Connection\StorageService;

/**
 * Storage, Application: handles ConnectStorageCommand.
 */
#[AsCommandHandler]
final readonly class ConnectStorageHandler
{
	public function __construct(
		private StorageConnectionRepository $connections,
		private ObjectStore $store,
		private Secrets $secrets,
		private Clock $clock,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when a field is not valid
	 * @throws StorageRefused            when the bucket cannot be written, read and cleaned
	 */
	public function __invoke(ConnectStorageCommand $command): void
	{
		$service = StorageService::tryFrom($command->service) ?? throw new \InvalidArgumentException('Choose the service that holds the bucket.');
		$address = $service->address($command->endpoint, $command->region, $command->account, $command->pathStyle);
		$pathStyle = $address['pathStyle'];
		[$endpoint, $region, $bucket, $accessKeyId, $prefix] = StorageConnection::valid($address['endpoint'], $address['region'], $command->bucket, $command->accessKeyId, $command->prefix);
		$existing = $this->connections->find();
		$secret = $command->secret;
		if ('' === $secret) {
			if (null === $existing || $existing->service() !== $service) {
				throw new \InvalidArgumentException('The secret access key is needed.');
			}
			$secret = $this->secrets->decrypt($existing->encryptedSecret());
		}
		$this->check(new Bucket($endpoint, $region, $bucket, $accessKeyId, $secret, $pathStyle, $prefix));

		$encrypted = '' === $command->secret ? '' : $this->secrets->encrypt($command->secret);
		if (null === $existing) {
			$this->connections->save(StorageConnection::connect($service, $endpoint, $region, $bucket, $accessKeyId, $encrypted, $pathStyle, $prefix, $this->clock->now()));
		} else {
			$existing->change($service, $endpoint, $region, $bucket, $accessKeyId, $encrypted, $pathStyle, $prefix, $this->clock->now());
			$this->connections->save($existing);
		}
	}

	/**
	 * Writes a small file, reads it back and removes it.
	 *
	 * @throws StorageRefused
	 */
	private function check(Bucket $bucket): void
	{
		$key = '.barney-check-'.bin2hex(random_bytes(6));
		$body = 'Barney checked it can use this bucket.';
		$this->store->put($bucket, $key, $body, 'text/plain');
		try {
			if ($this->store->get($bucket, $key)['body'] !== $body) {
				throw StorageRefused::because('Barney wrote a file to the bucket but read back something else.');
			}
		} catch (\App\Shared\Domain\Exception\NotFound) {
			throw StorageRefused::because('Barney wrote a file to the bucket but could not read it back.');
		} finally {
			$this->store->delete($bucket, $key);
		}
	}
}
