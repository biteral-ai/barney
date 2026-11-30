<?php

declare(strict_types=1);

namespace App\Projects\Infrastructure\Persistence;

use App\Projects\Domain\Project\DuplicateProjectKey;
use App\Projects\Domain\Project\Project;
use App\Projects\Domain\Project\ProjectKey;
use App\Projects\Domain\Project\ProjectRepository;
use App\Shared\Domain\Identifier\ProjectId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Projects, Infrastructure: projects in the database (table `projects_project`).
 */
final readonly class DoctrineProjectRepository implements ProjectRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function remove(Project $project): void
	{
		$this->entities->remove($project);
		$this->entities->flush();
	}

	public function add(Project $project): void
	{
		if (null !== $this->findByKey($project->key())) {
			throw DuplicateProjectKey::of($project->key());
		}
		$this->entities->persist($project);
		$this->entities->flush();
	}

	public function save(Project $project): void
	{
		$this->entities->persist($project);
		$this->entities->flush();
	}

	public function find(ProjectId $id): ?Project
	{
		return $this->entities->find(Project::class, $id);
	}

	public function findByKey(ProjectKey $key): ?Project
	{
		return $this->entities->getRepository(Project::class)->findOneBy(['key' => $key->value]);
	}

	public function all(): array
	{
		return array_values($this->entities->getRepository(Project::class)->findBy([], ['createdAt' => 'ASC']));
	}
}
