<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Shared kernel, Application port: asks a query of its single handler.
 */
interface QueryBus
{
	/**
	 * @template T of object
	 *
	 * @param class-string<T> $expected the read model the query answers with
	 *
	 * @return T
	 */
	public function ask(Query $query, string $expected): object;
}
