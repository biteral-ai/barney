<?php

declare(strict_types=1);

namespace App\Terminals\Presentation\Http;

use App\Shared\Application\Bus\QueryBus;
use App\Terminals\Application\Query\TerminalsQuery;
use App\Terminals\Application\Query\TerminalsView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Terminals, Presentation: what the terminal logs panel asks every POLL_SECONDS seconds while its
 * tab is shown (`/terminals/live`, JSON). `known[<key>]=<version>` names the versions the panel
 * already holds; those come back without their text.
 *
 * Polled rather than pushed, as the dashboard (DashboardController): the worker saves a step's
 * output at most every two seconds, so a push would arrive no sooner, and a plain request keeps
 * the session and the Content Security Policy every page already has.
 */
final readonly class TerminalsController
{
	public const int POLL_SECONDS = 2;

	private const string KEY = '/^[a-z]+:[a-z0-9-]{1,60}$/D';

	private const string VERSION = '/^[0-9a-f]{16}$/D';

	public function __construct(
		private QueryBus $queries,
		private TerminalsJson $json,
	) {
	}

	#[Route('/terminals/live', name: 'terminals_live', methods: ['GET'])]
	public function live(Request $request): JsonResponse
	{
		$known = [];
		$asked = $request->query->all()['known'] ?? [];
		if (\is_array($asked)) {
			foreach ($asked as $key => $version) {
				if (\is_string($key) && \is_string($version) && 1 === preg_match(self::KEY, $key) && 1 === preg_match(self::VERSION, $version)) {
					$known[$key] = $version;
				}
			}
		}

		$response = new JsonResponse($this->json->of($this->queries->ask(new TerminalsQuery(), TerminalsView::class), $known));
		$response->headers->set('Cache-Control', 'no-store');

		return $response;
	}
}
