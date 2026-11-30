<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Persistence;

use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Shared\Domain\Identifier\ProjectId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Environments, Infrastructure: environments in the database (table `environments_environment`).
 */
final readonly class DoctrineEnvironmentRepository implements EnvironmentRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function add(Environment $environment): void
	{
		$this->entities->persist($environment);
		$this->entities->flush();
	}

	public function save(Environment $environment): void
	{
		$this->entities->flush();
	}

	public function remove(Environment $environment): void
	{
		$this->entities->remove($environment);
		$this->entities->flush();
	}

	public function ofProject(ProjectId $projectId): ?Environment
	{
		return $this->entities->getRepository(Environment::class)->findOneBy(['projectId' => $projectId]);
	}

	public function all(): array
	{
		return array_values($this->entities->getRepository(Environment::class)->findAll());
	}
}
