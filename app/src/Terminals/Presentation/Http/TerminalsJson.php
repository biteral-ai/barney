<?php

declare(strict_types=1);

namespace App\Terminals\Presentation\Http;

use App\Terminals\Application\Query\Terminal;
use App\Terminals\Application\Query\TerminalsView;

/**
 * Terminals, Presentation: the terminals as the panel's script reads them (terminals_controller.js),
 * on the page and from `/terminals/live`. A terminal whose version the panel already holds comes
 * without its text (`text: null`), so a poll carries only what changed.
 */
final class TerminalsJson
{
	/**
	 * @param array<string, string> $known the versions the panel holds, by terminal key
	 *
	 * @return array{terminals: list<array{key: string, title: string, run: string, state: string, heard: int, version: string, text: ?string}>}
	 */
	public function of(TerminalsView $view, array $known = []): array
	{
		return ['terminals' => array_map(static fn (Terminal $terminal): array => [
			'key' => $terminal->key,
			'title' => $terminal->title,
			'run' => $terminal->run,
			'state' => $terminal->state,
			'heard' => $terminal->heardAt->getTimestamp(),
			'version' => $terminal->version,
			'text' => ($known[$terminal->key] ?? null) === $terminal->version ? null : $terminal->text,
		], $view->terminals)];
	}
}
