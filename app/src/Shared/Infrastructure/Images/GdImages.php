<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Images;

use App\Shared\Application\Port\Images;

/**
 * Shared kernel, Infrastructure: Images with PHP's GD. Only PNG, JPEG and WebP are read, never SVG
 * (which can carry scripts). Pictures over 8,000 pixels on a side are refused before decoding,
 * since decoding allocates width times height.
 */
final readonly class GdImages implements Images
{
	private const int MAX_SIDE = 8000;

	public function square(string $bytes, int $size): string
	{
		if ($size < 1) {
			throw new \InvalidArgumentException('A picture is made at least one pixel wide.');
		}
		if (\strlen($bytes) > self::MAX_BYTES) {
			throw new \InvalidArgumentException('The picture is larger than 5 MB.');
		}
		$info = '' === $bytes ? false : @getimagesizefromstring($bytes);
		if (false === $info || !\in_array($info[2], [\IMAGETYPE_PNG, \IMAGETYPE_JPEG, \IMAGETYPE_WEBP], true)) {
			throw new \InvalidArgumentException('That is not a PNG, JPEG or WebP picture.');
		}
		[$width, $height] = [$info[0], $info[1]];
		if ($width < 1 || $height < 1 || $width > self::MAX_SIDE || $height > self::MAX_SIDE) {
			throw new \InvalidArgumentException('The picture must be at most 8,000 pixels on each side.');
		}
		$source = @imagecreatefromstring($bytes);
		if (false === $source) {
			throw new \InvalidArgumentException('The picture could not be read.');
		}
		$side = min($width, $height);
		$canvas = imagecreatetruecolor($size, $size);
		imagealphablending($canvas, false);
		imagesavealpha($canvas, true);
		imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
		imagecopyresampled($canvas, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), $size, $size, $side, $side);
		ob_start();
		imagewebp($canvas, null, 88);
		$webp = (string) ob_get_clean();
		if ('' === $webp) {
			throw new \InvalidArgumentException('The picture could not be written again.');
		}

		return $webp;
	}
}
