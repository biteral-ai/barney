<?php

declare(strict_types=1);

namespace App\Dashboard\Presentation\Http;

use App\Dashboard\Application\Query\DashboardQuery;
use App\Dashboard\Application\Query\DashboardView;
use App\Projects\Application\Port\CurrentProject;
use App\Shared\Application\Bus\QueryBus;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * Dashboard, Presentation: the dashboard, drawn by dashboard_controller.js, and what it asks every
 * POLL_SECONDS seconds while it is shown (`/dashboard/live`, JSON). Opening Barney at its root
 * (`/`) shows it with no project chosen; `/dashboard` keeps the one chosen, marked on the map.
 * Choosing a project on the map comes back here.
 *
 * Polled rather than pushed: the containers' figures change only when the sampler saves them,
 * every two seconds, so a push would arrive no sooner; and a plain request keeps the session,
 * the sign-in and the Content Security Policy every page already has, with no hub to run or keys
 * to keep. The page draws a change (a turn starting, a container appearing) by comparing one
 * answer with the one before.
 */
final readonly class DashboardController
{
	public const int POLL_SECONDS = 2;

	public function __construct(
		private QueryBus $queries,
		private DashboardJson $json,
		private Environment $twig,
		private CurrentProject $current,
	) {
	}

	#[Route('/', name: 'home', methods: ['GET'])]
	public function home(): Response
	{
		$this->current->clear();

		return $this->show();
	}

	#[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
	public function show(): Response
	{
		$view = $this->queries->ask(new DashboardQuery(), DashboardView::class);

		return new Response($this->twig->render('dashboard/show.html.twig', [
			'snapshot' => $this->json->of($view),
			'pollSeconds' => self::POLL_SECONDS,
			'chosen' => $this->current->get()?->key,
		]));
	}

	#[Route('/dashboard/live', name: 'dashboard_live', methods: ['GET'])]
	public function live(): JsonResponse
	{
		$response = new JsonResponse($this->json->of($this->queries->ask(new DashboardQuery(), DashboardView::class)));
		$response->headers->set('Cache-Control', 'no-store');

		return $response;
	}
}
