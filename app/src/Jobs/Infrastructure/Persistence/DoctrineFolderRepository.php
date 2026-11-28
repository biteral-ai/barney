<?php

declare(strict_types=1);

namespace App\Jobs\Infrastructure\Persistence;

use App\Jobs\Domain\Folder\Folder;
use App\Jobs\Domain\Folder\FolderId;
use App\Jobs\Domain\Folder\FolderRepository;
use App\Jobs\Domain\Job\Job;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Jobs, Infrastructure: folders in the database (table `jobs_folder`).
 */
final readonly class DoctrineFolderRepository implements FolderRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function save(Folder $folder): void
	{
		$this->entities->persist($folder);
		$this->entities->flush();
	}

	public function get(FolderId $id, ProjectId $projectId): Folder
	{
		$folder = $this->entities->getRepository(Folder::class)->findOneBy(['id' => $id, 'projectId' => $projectId]);

		return $folder ?? throw new NotFound('No such folder.');
	}

	public function in(ProjectId $projectId): array
	{
		/** @var list<Folder> $folders */
		$folders = $this->entities->getRepository(Folder::class)->findBy(['projectId' => $projectId], ['name' => 'ASC']);

		return $folders;
	}

	public function remove(Folder $folder): void
	{
		foreach ($this->entities->getRepository(Job::class)->findBy(['projectId' => $folder->projectId(), 'folderId' => $folder->id()]) as $job) {
			$job->fileIn(null);
		}
		$this->entities->remove($folder);
		$this->entities->flush();
	}
}
