<?php

declare(strict_types=1);

namespace App\Projects\Application\Command;

use App\Projects\Domain\Project\ProjectRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Port\Images;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use App\Storage\Application\Command\PutFileCommand;

/**
 * Projects, Application: handles SetProjectLogoCommand. The file is named after the project and
 * its content (a new logo is a new name, so a browser never shows an old one from its cache). The
 * previous file stays in the bucket: a backup made while it was shown points at it, and a restore
 * of that backup must find it (each is a few kilobytes).
 */
#[AsCommandHandler]
final readonly class SetProjectLogoHandler
{
	public const string FOLDER = 'project-logos';

	public function __construct(
		private ProjectRepository $projects,
		private Images $images,
		private CommandBus $commands,
	) {
	}

	/**
	 * @throws NotFound                  when there is no such project
	 * @throws \InvalidArgumentException when the picture is not one Barney takes
	 * @throws DomainException           when no bucket is connected, or it refuses
	 */
	public function __invoke(SetProjectLogoCommand $command): void
	{
		$project = $this->projects->find(ProjectId::fromString($command->projectId)) ?? throw new NotFound('No such project.');
		$webp = $this->images->square($command->picture, 512);
		$file = $project->id()->toString().'-'.substr(hash('sha256', $webp), 0, 12).'.webp';
		$this->commands->dispatch(new PutFileCommand(self::FOLDER, $file, $webp, 'image/webp'));
		$project->showLogo($file);
		$this->projects->save($project);
	}
}
