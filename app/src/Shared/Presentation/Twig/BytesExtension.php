<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Shared, Presentation: `bytes`, a size as people read it: "512 B", "12 KB", "3.4 MB", "1.2 GB"
 * (powers of 1024; whole kilobytes, rounded up, one decimal above).
 */
final readonly class BytesExtension
{
	#[AsTwigFilter('bytes')]
	public function bytes(int $bytes): string
	{
		if ($bytes < 1024) {
			return $bytes.' B';
		}
		if ($bytes < 1024 ** 2) {
			return (int) ceil($bytes / 1024).' KB';
		}
		if ($bytes < 1024 ** 3) {
			return number_format($bytes / 1024 ** 2, 1).' MB';
		}

		return number_format($bytes / 1024 ** 3, 1).' GB';
	}
}
