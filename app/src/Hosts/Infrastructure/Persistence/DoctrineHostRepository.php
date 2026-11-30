<?php

declare(strict_types=1);

namespace App\Hosts\Infrastructure\Persistence;

use App\Hosts\Domain\Host\DuplicateHostKey;
use App\Hosts\Domain\Host\Host;
use App\Hosts\Domain\Host\HostId;
use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Hosts, Infrastructure: work hosts in the database (table `hosts_host`).
 */
final readonly class DoctrineHostRepository implements HostRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function add(Host $host): void
	{
		if (null !== $this->findByKey($host->key())) {
			throw DuplicateHostKey::of($host->key());
		}
		$this->entities->persist($host);
		$this->entities->flush();
	}

	public function save(Host $host): void
	{
		$this->entities->flush();
	}

	public function remove(Host $host): void
	{
		$this->entities->remove($host);
		$this->entities->flush();
	}

	public function find(HostId $id): ?Host
	{
		return $this->entities->find(Host::class, $id);
	}

	public function findByKey(HostKey $key): ?Host
	{
		return $this->entities->getRepository(Host::class)->findOneBy(['key' => $key->value]);
	}

	public function all(): array
	{
		return array_values($this->entities->getRepository(Host::class)->findBy([], ['createdAt' => 'ASC']));
	}
}
