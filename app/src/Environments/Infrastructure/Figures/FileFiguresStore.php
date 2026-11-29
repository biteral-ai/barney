<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Figures;

use App\Environments\Application\Figures\Figures;
use App\Environments\Application\Port\FiguresStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Environments, Infrastructure: the figures as one JSON file, `var/state/figures.json`, replaced
 * whole by a rename so a page never reads half of it. Not in the database: written every two
 * seconds, it would take SQLite's one writer from the work that matters. Not in a backup either,
 * which is right: it describes the moment, and the sampler writes it again within seconds.
 */
final readonly class FileFiguresStore implements FiguresStore
{
	public function __construct(
		#[Autowire('%kernel.project_dir%/var/state/figures.json')]
		private string $path,
	) {
	}

	public function save(Figures $figures): void
	{
		$folder = dirname($this->path);
		if (!is_dir($folder) && !mkdir($folder, 0o700, true) && !is_dir($folder)) {
			throw new \RuntimeException('Could not make '.$folder.'.');
		}
		$temporary = $this->path.'.'.bin2hex(random_bytes(4));
		if (false === file_put_contents($temporary, json_encode($figures->toArray(), \JSON_THROW_ON_ERROR)) || !rename($temporary, $this->path)) {
			@unlink($temporary);
			throw new \RuntimeException('Could not write '.$this->path.'.');
		}
	}

	public function latest(): ?Figures
	{
		$json = @file_get_contents($this->path);
		if (false === $json) {
			return null;
		}
		try {
			$data = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);

			return is_array($data) ? Figures::fromArray($data) : null;
		} catch (\JsonException|\InvalidArgumentException) {
			return null;
		}
	}
}
