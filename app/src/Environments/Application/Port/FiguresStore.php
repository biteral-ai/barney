<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

use App\Environments\Application\Figures\Figures;

/**
 * Environments, Application port: where the sampler leaves the latest figures for the pages to read.
 * Written by one process, read by many; a read never sees a half-written copy.
 */
interface FiguresStore
{
	public function save(Figures $figures): void;

	public function latest(): ?Figures;
}
