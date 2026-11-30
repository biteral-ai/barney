<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Shared kernel, Presentation: the headers every answer carries: the content security policy
 * (ContentSecurityPolicy; an answer that sets its own, like a served file's, keeps it), no framing,
 * no guessing of content types, and no full address sent to other sites.
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: -16)]
final readonly class SecurityHeadersListener
{
	public function __construct(private ContentSecurityPolicy $policy)
	{
	}

	public function __invoke(ResponseEvent $event): void
	{
		if (!$event->isMainRequest()) {
			return;
		}
		$headers = $event->getResponse()->headers;
		if (!$headers->has('Content-Security-Policy')) {
			$headers->set('Content-Security-Policy', $this->policy->header());
		}
		$headers->set('X-Frame-Options', 'DENY');
		$headers->set('X-Content-Type-Options', 'nosniff');
		$headers->set('Referrer-Policy', 'same-origin');
	}
}
