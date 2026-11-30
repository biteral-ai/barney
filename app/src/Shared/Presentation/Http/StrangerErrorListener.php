<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Shared kernel, Presentation: in a development installation (debug on), a failure shows its full
 * trace to whoever is signed in, and only a status line to anyone else: a stranger at the door must
 * not read Barney's code, paths and configuration from an error page. After the failure is logged
 * (Symfony's ErrorListener logs at priority 0 and renders at -128).
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: -64)]
final readonly class StrangerErrorListener
{
	public function __construct(
		private Security $security,
		#[Autowire('%kernel.debug%')]
		private bool $debug,
	) {
	}

	public function __invoke(ExceptionEvent $event): void
	{
		if (!$this->debug || null !== $this->security->getUser()) {
			return;
		}
		$throwable = $event->getThrowable();
		$status = $throwable instanceof HttpExceptionInterface ? $throwable->getStatusCode() : Response::HTTP_INTERNAL_SERVER_ERROR;
		$headers = $throwable instanceof HttpExceptionInterface ? $throwable->getHeaders() : [];
		$event->setResponse(new Response($status.' '.(Response::$statusTexts[$status] ?? 'Error'), $status, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']));
		$event->stopPropagation();
	}
}
