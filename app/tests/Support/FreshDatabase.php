<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/**
 * Test support: gives each test an empty database built from the mappings. The migrations are
 * checked against the same mappings by `doctrine:schema:validate` in `task ci`.
 */
trait FreshDatabase
{
	protected static function resetDatabase(EntityManagerInterface $entities): void
	{
		$schema = new SchemaTool($entities);
		$metadata = $entities->getMetadataFactory()->getAllMetadata();
		$schema->dropSchema($metadata);
		$schema->createSchema($metadata);
		$entities->clear();
	}
}
