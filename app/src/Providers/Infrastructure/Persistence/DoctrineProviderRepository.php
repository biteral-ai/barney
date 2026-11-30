<?php

declare(strict_types=1);

namespace App\Providers\Infrastructure\Persistence;

use App\Providers\Domain\Provider\Provider;
use App\Providers\Domain\Provider\ProviderRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Providers, Infrastructure: providers in the database (table `providers_provider`).
 */
final readonly class DoctrineProviderRepository implements ProviderRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function add(Provider $provider): void
	{
		$this->entities->persist($provider);
		$this->entities->flush();
	}

	public function save(Provider $provider): void
	{
		$this->entities->flush();
	}

	public function remove(Provider $provider): void
	{
		$this->entities->remove($provider);
		$this->entities->flush();
	}

	public function findByKey(string $key): ?Provider
	{
		return $this->entities->getRepository(Provider::class)->findOneBy(['key' => $key]);
	}

	public function all(): array
	{
		return array_values($this->entities->getRepository(Provider::class)->findBy([], ['createdAt' => 'ASC']));
	}
}
