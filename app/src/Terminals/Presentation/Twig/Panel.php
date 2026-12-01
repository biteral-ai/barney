<?php

declare(strict_types=1);

namespace App\Terminals\Presentation\Twig;

use App\Shared\Application\Bus\QueryBus;
use App\Terminals\Application\Query\TerminalsQuery;
use App\Terminals\Application\Query\TerminalsView;
use App\Terminals\Presentation\Http\TerminalsController;
use App\Terminals\Presentation\Http\TerminalsJson;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Terminals, Presentation: the terminal logs panel at the foot of every Page
 * (`<twig:Terminals:Panel />`): a tab per source of output, drawn and kept current by
 * terminals_controller.js from the terminals given here and from `/terminals/live`.
 * Template: templates/components/Terminals/Panel.html.twig.
 *
 * Left out of a part's refresh (refresh_controller.js asks the whole page again but keeps only
 * its own part), which would otherwise carry every terminal's text every two seconds for nothing.
 */
#[AsTwigComponent('Terminals:Panel', template: 'components/Terminals/Panel.html.twig')]
final class Panel
{
	public function __construct(
		private readonly QueryBus $queries,
		private readonly TerminalsJson $json,
		private readonly RequestStack $requests,
	) {
	}

	public function shown(): bool
	{
		return 'refresh' !== $this->requests->getCurrentRequest()?->headers->get('X-Requested-With');
	}

	/**
	 * @return array{terminals: list<array{key: string, title: string, run: string, state: string, heard: int, version: string, text: ?string}>}
	 */
	public function snapshot(): array
	{
		return $this->json->of($this->queries->ask(new TerminalsQuery(), TerminalsView::class));
	}

	public function pollMilliseconds(): int
	{
		return TerminalsController::POLL_SECONDS * 1000;
	}
}
