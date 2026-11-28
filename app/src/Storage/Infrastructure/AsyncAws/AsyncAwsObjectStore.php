<?php

declare(strict_types=1);

namespace App\Storage\Infrastructure\AsyncAws;

use App\Shared\Domain\Exception\NotFound;
use App\Storage\Application\Port\Bucket;
use App\Storage\Application\Port\ObjectStore;
use App\Storage\Application\Port\StorageRefused;
use App\Storage\Application\Port\StoredObject;
use AsyncAws\Core\Configuration;
use AsyncAws\Core\Credentials\ConfigurationProvider;
use AsyncAws\Core\Exception\Exception as AwsException;
use AsyncAws\Core\Exception\Http\ClientException;
use AsyncAws\Core\Exception\Http\NetworkException;
use AsyncAws\S3\Exception\NoSuchKeyException;
use AsyncAws\S3\S3Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Storage, Infrastructure: ObjectStore with AsyncAws's S3 client, over Symfony's HTTP client.
 *
 * A client is made per call from the installation's bucket settings, with only those keys as
 * credentials (ConfigurationProvider): never the server's environment, shared files or a cloud
 * instance's metadata. Chunked uploads are off, since some S3-compatible services refuse them.
 */
final readonly class AsyncAwsObjectStore implements ObjectStore
{
	public function __construct(private HttpClientInterface $http)
	{
	}

	public function put(Bucket $bucket, string $key, string $body, string $contentType): void
	{
		$this->call(fn () => $this->client($bucket)->putObject(['Bucket' => $bucket->name, 'Key' => $bucket->key($key), 'Body' => $body, 'ContentType' => $contentType])->resolve());
	}

	public function get(Bucket $bucket, string $key): array
	{
		return $this->call(function () use ($bucket, $key): array {
			try {
				$object = $this->client($bucket)->getObject(['Bucket' => $bucket->name, 'Key' => $bucket->key($key)]);

				return ['body' => $object->getBody()->getContentAsString(), 'contentType' => $object->getContentType() ?? 'application/octet-stream'];
			} catch (NoSuchKeyException) {
				throw new NotFound('No such file in the bucket.');
			} catch (ClientException $refused) {
				if (404 === $refused->getResponse()->getStatusCode()) {
					throw new NotFound('No such file in the bucket.');
				}
				throw $refused;
			}
		});
	}

	public function delete(Bucket $bucket, string $key): void
	{
		$this->call(fn () => $this->client($bucket)->deleteObject(['Bucket' => $bucket->name, 'Key' => $bucket->key($key)])->resolve());
	}

	public function list(Bucket $bucket, string $folder): array
	{
		return $this->call(function () use ($bucket, $folder): array {
			$start = '' === $bucket->prefix ? 0 : \strlen($bucket->prefix) + 1;
			$objects = [];
			foreach ($this->client($bucket)->listObjectsV2(['Bucket' => $bucket->name, 'Prefix' => $bucket->key($folder)])->getContents() as $object) {
				$objects[] = new StoredObject(substr((string) $object->getKey(), $start), (int) $object->getSize(), $object->getLastModified() ?? new \DateTimeImmutable('@0'));
			}

			return $objects;
		});
	}

	private function client(Bucket $bucket): S3Client
	{
		$configuration = [
			Configuration::OPTION_REGION => $bucket->region,
			Configuration::OPTION_ACCESS_KEY_ID => $bucket->accessKeyId,
			Configuration::OPTION_SECRET_ACCESS_KEY => $bucket->secret,
			Configuration::OPTION_PATH_STYLE_ENDPOINT => $bucket->pathStyle ? 'true' : 'false',
			Configuration::OPTION_SEND_CHUNKED_BODY => 'false',
		];
		if (null !== $bucket->endpoint) {
			$configuration[Configuration::OPTION_ENDPOINT] = $bucket->endpoint;
		}

		return new S3Client($configuration, new ConfigurationProvider(), $this->http);
	}

	/**
	 * Runs a call to the service, turning its failures into StorageRefused with a sentence a person
	 * can act on.
	 *
	 * @template T
	 *
	 * @param callable(): T $call
	 *
	 * @return T
	 *
	 * @throws StorageRefused
	 * @throws NotFound
	 */
	private function call(callable $call): mixed
	{
		try {
			return $call();
		} catch (NotFound $notFound) {
			throw $notFound;
		} catch (NetworkException $unreachable) {
			throw StorageRefused::because('The storage service could not be reached: '.$unreachable->getMessage());
		} catch (ClientException $refused) {
			$code = $refused->getAwsCode() ?? (string) $refused->getResponse()->getStatusCode();
			throw StorageRefused::because(match ($code) {
				'NoSuchBucket' => 'There is no such bucket at this address. Check its name and region.', 'InvalidAccessKeyId' => 'The service does not know this access key ID.', 'SignatureDoesNotMatch' => 'The secret access key does not match the access key ID.', 'AccessDenied', '403' => 'The service refused: these keys may not write, read and remove files in this bucket.', default => 'The storage service refused ('.$code.'): '.($refused->getAwsMessage() ?? $refused->getMessage()),
			});
		} catch (AwsException $failed) {
			throw StorageRefused::because('The storage service failed: '.$failed->getMessage());
		}
	}
}
