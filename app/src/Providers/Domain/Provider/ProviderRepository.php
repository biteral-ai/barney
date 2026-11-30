<?php

declare(strict_types=1);

namespace App\Providers\Domain\Provider;

/**
 * Providers, Domain port: where providers are kept.
 */
interface ProviderRepository
{
	public function add(Provider $provider): void;

	public function save(Provider $provider): void;

	public function remove(Provider $provider): void;

	public function findByKey(string $key): ?Provider;

	/**
	 * @return list<Provider>
	 */
	public function all(): array;
}
