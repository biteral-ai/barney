<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Shared kernel, Presentation: the container's health check.
 *
 * Answers 200 only when the database answers, so a container whose SQLite file is missing or
 * unreadable is reported unhealthy instead of serving error pages.
 */
final readonly class HealthController
{
	public function __construct(private Connection $connection)
	{
	}

	#[Route('/health', name: 'health', methods: ['GET'])]
	public function __invoke(): JsonResponse
	{
		$this->connection->executeQuery('SELECT 1');

		return new JsonResponse(['status' => 'ok']);
	}
}
