<?php

declare(strict_types=1);

namespace App\Shared\Application\Port;

/**
 * Shared kernel, Application port: makes an uploaded picture safe and uniform. It is decoded and
 * drawn again, so nothing it carried survives (metadata, anything hidden in the file), centred and
 * cut square, scaled to the size asked, and written as WebP.
 */
interface Images
{
	/** The largest upload accepted, in bytes. */
	public const int MAX_BYTES = 5 * 1024 * 1024;

	/**
	 * @throws \InvalidArgumentException when it is not a PNG, JPEG or WebP picture, or is too large
	 */
	public function square(string $bytes, int $size): string;
}
