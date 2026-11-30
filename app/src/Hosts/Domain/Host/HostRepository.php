<?php

declare(strict_types=1);

namespace App\Hosts\Domain\Host;

/**
 * Hosts, Domain port: where work hosts are kept.
 */
interface HostRepository
{
	/**
	 * @throws DuplicateHostKey
	 */
	public function add(Host $host): void;

	public function save(Host $host): void;

	public function remove(Host $host): void;

	public function find(HostId $id): ?Host;

	public function findByKey(HostKey $key): ?Host;

	/**
	 * @return list<Host>
	 */
	public function all(): array;
}
