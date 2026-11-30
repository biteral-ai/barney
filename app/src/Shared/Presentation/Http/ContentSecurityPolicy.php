<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFunction;

/**
 * Shared kernel, Presentation: what every page may load, and the one-request nonce that lets its
 * own inline scripts run (the theme script in base.html.twig, the import map). Pages load scripts,
 * styles, fonts and images from Barney only: an image an agent wrote into a reply cannot be fetched
 * from elsewhere, so a reply cannot carry what the agent read out of the browser
 * (SecurityHeadersListener).
 */
final readonly class ContentSecurityPolicy
{
	private const string ATTRIBUTE = '_barney_csp_nonce';

	public function __construct(private RequestStack $requests)
	{
	}

	/**
	 * The nonce of the request being answered, made on first use.
	 */
	#[AsTwigFunction('csp_nonce')]
	public function nonce(): string
	{
		$request = $this->requests->getMainRequest();
		if (null === $request) {
			return '';
		}
		$nonce = $request->attributes->get(self::ATTRIBUTE);
		if (!\is_string($nonce)) {
			$nonce = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
			$request->attributes->set(self::ATTRIBUTE, $nonce);
		}

		return $nonce;
	}

	/**
	 * The policy for a page, with this request's nonce.
	 */
	public function header(): string
	{
		return implode('; ', [
			"default-src 'self'",
			"script-src 'self' 'nonce-".$this->nonce()."'",
			"style-src 'self' 'unsafe-inline'",
			"img-src 'self' data: blob:",
			"font-src 'self'",
			"connect-src 'self'",
			"object-src 'none'",
			"base-uri 'none'",
			"form-action 'self'",
			"frame-ancestors 'none'",
		]);
	}
}
