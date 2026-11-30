<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Port\Images;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Storage\Application\Command\PutFileCommand;

/**
 * Hosts, Application: handles SetHostImageCommand, as a project's logo (Projects'
 * SetProjectLogoHandler): the file is named after the host and its content, and the previous one
 * stays in the bucket for the backups that point at it.
 */
#[AsCommandHandler]
final readonly class SetHostImageHandler
{
	public const string FOLDER = 'host-images';

	public function __construct(
		private HostRepository $hosts,
		private Images $images,
		private CommandBus $commands,
	) {
	}

	/**
	 * @throws NotFound                  when there is no such host
	 * @throws \InvalidArgumentException when the picture is not one Barney takes
	 * @throws DomainException           when no bucket is connected, or it refuses
	 */
	public function __invoke(SetHostImageCommand $command): void
	{
		$host = $this->hosts->findByKey(HostKey::fromString($command->hostKey)) ?? throw new NotFound('No such host.');
		$webp = $this->images->square($command->picture, 512);
		$file = $host->id()->toString().'-'.substr(hash('sha256', $webp), 0, 12).'.webp';
		$this->commands->dispatch(new PutFileCommand(self::FOLDER, $file, $webp, 'image/webp'));
		$host->showImage($file);
		$this->hosts->save($host);
	}
}
