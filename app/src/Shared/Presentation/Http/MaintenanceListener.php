<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use App\Shared\Application\Port\MaintenanceMode;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

/**
 * Shared kernel, Presentation: while Barney is under maintenance (MaintenanceMode), every page
 * answers 503 with a page saying so, before anything reads the database.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 512)]
final readonly class MaintenanceListener
{
	public function __construct(
		private MaintenanceMode $flag,
		private Environment $twig,
	) {
	}

	public function __invoke(RequestEvent $event): void
	{
		if (!$event->isMainRequest() || !$this->flag->isOn()) {
			return;
		}
		$response = new Response($this->twig->render('maintenance.html.twig'), Response::HTTP_SERVICE_UNAVAILABLE);
		$response->headers->set('Retry-After', '30');
		$response->headers->set('Cache-Control', 'no-store');
		$event->setResponse($response);
	}
}
