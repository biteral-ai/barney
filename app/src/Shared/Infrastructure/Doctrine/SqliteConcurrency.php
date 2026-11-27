<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * Shared kernel, Infrastructure: lets the web app and the worker use the one SQLite file at the
 * same time.
 *
 * In write-ahead-log mode readers never block the writer and the writer never blocks readers;
 * a writer that finds the file locked waits up to ten seconds instead of failing at once. Set on
 * every connection, because the busy timeout is per connection.
 */
#[AsMiddleware]
final class SqliteConcurrency implements Middleware
{
	public function wrap(Driver $driver): Driver
	{
		return new class($driver) extends AbstractDriverMiddleware {
			public function connect(#[\SensitiveParameter] array $params): Connection
			{
				$connection = parent::connect($params);
				if (isset($params['path']) || 'pdo_sqlite' === ($params['driver'] ?? null) || 'sqlite3' === ($params['driver'] ?? null)) {
					$connection->exec('PRAGMA journal_mode = WAL');
					$connection->exec('PRAGMA busy_timeout = 10000');
					$connection->exec('PRAGMA synchronous = NORMAL');
				}

				return $connection;
			}
		};
	}
}
