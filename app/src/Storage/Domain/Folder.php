<?php

declare(strict_types=1);

namespace App\Storage\Domain;

/**
 * Storage, Domain: the folders Barney keeps in its bucket, one per kind of file. Only the image
 * folders are ever served to a browser; backups never are.
 */
enum Folder: string
{
	case ProjectLogos = 'project-logos';
	case ProfileImages = 'profile-images';
	case HostImages = 'host-images';
	case Backups = 'backups';

	public function isServed(): bool
	{
		return self::Backups !== $this;
	}
}
