<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

use App\Environments\Application\Figures\Figures;

/**
 * Environments, Application read model: the latest figures, null when the sampler never saved
 * any, and whether they are current (saved in the last ContainerFiguresHandler::CURRENT_FOR
 * seconds); old figures mean the sampler is not running.
 */
final readonly class ContainerFiguresView
{
	public function __construct(
		public ?Figures $figures,
		public bool $current,
	) {
	}
}
