<?php

declare(strict_types=1);

namespace App\Jobs\Domain\Folder;

use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;

/**
 * Jobs, Domain port: where folders are kept. Every read takes the project.
 */
interface FolderRepository
{
	public function save(Folder $folder): void;

	/**
	 * @throws NotFound when there is no such folder in this project
	 */
	public function get(FolderId $id, ProjectId $projectId): Folder;

	/**
	 * The project's folders, by name.
	 *
	 * @return list<Folder>
	 */
	public function in(ProjectId $projectId): array;

	/**
	 * Removes the folder; its jobs stay, out of any folder.
	 */
	public function remove(Folder $folder): void;
}
