<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use App\Shared\Application\Port\Images;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

/**
 * Shared, Presentation: the picture a PictureField's form sent (`picture`), for any of them: a
 * project's logo, a host's picture, a person's profile image. Its bytes are checked to be an image
 * when it is drawn again (Images).
 */
final class UploadedPicture
{
	/**
	 * The uploaded picture's bytes.
	 *
	 * @throws \InvalidArgumentException when none arrived, or it is over the limit
	 */
	public static function from(Request $request): string
	{
		$file = $request->files->get('picture');
		if (!$file instanceof UploadedFile || !$file->isValid()) {
			throw new \InvalidArgumentException('Choose a picture to upload (PNG, JPEG or WebP, 5 MB at most).');
		}
		if ($file->getSize() > Images::MAX_BYTES) {
			throw new \InvalidArgumentException('The picture is larger than 5 MB.');
		}

		return $file->getContent();
	}
}
