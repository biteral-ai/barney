<?php

declare(strict_types=1);

namespace App\Access\Application\Command;

use App\Access\Domain\Person\EmailAddress;
use App\Access\Domain\Person\PersonRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Port\Images;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Storage\Application\Command\PutFileCommand;

/**
 * Access, Application: handles SetProfileImageCommand. The file is named after the person and its
 * content. The previous file stays in the bucket: a backup made while it was shown points at it,
 * and a restore of that backup must find it (each is a few kilobytes).
 */
#[AsCommandHandler]
final readonly class SetProfileImageHandler
{
	public const string FOLDER = 'profile-images';

	public function __construct(
		private PersonRepository $people,
		private Images $images,
		private CommandBus $commands,
	) {
	}

	/**
	 * @throws NotFound                  when there is no such person
	 * @throws \InvalidArgumentException when the picture is not one Barney takes
	 * @throws DomainException           when no bucket is connected, or it refuses
	 */
	public function __invoke(SetProfileImageCommand $command): void
	{
		$person = $this->people->findByEmail(EmailAddress::fromString($command->email)) ?? throw new NotFound('No such person.');
		$webp = $this->images->square($command->picture, 256);
		$file = $person->id()->toString().'-'.substr(hash('sha256', $webp), 0, 12).'.webp';
		$this->commands->dispatch(new PutFileCommand(self::FOLDER, $file, $webp, 'image/webp'));
		$person->showImage($file);
		$this->people->save($person);
	}
}
