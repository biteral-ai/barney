<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Cache\CacheItemPoolInterface;

/**
 * Test support: forgets the sign-in tries counted so far and the codes already used. Both are
 * kept in caches that outlive a test (and a run), so a test that signs in starts by clearing them.
 */
trait FreshLimits
{
	protected static function resetLimits(): void
	{
		foreach (['cache.rate_limiter', 'cache.app'] as $pool) {
			$cache = self::getContainer()->get($pool);
			\assert($cache instanceof CacheItemPoolInterface);
			$cache->clear();
		}
	}
}
