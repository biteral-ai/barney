<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Shared kernel, Presentation: the Settings entry in the navigation opens its first section. Each
 * section belongs to its own context (hosts to Hosts, providers to Providers, and so on); a
 * project's own settings are reached from the project at the top of the left column.
 */
final readonly class SettingsController
{
	public function __construct(private UrlGeneratorInterface $urls)
	{
	}

	#[Route('/settings', name: 'settings', methods: ['GET'])]
	public function __invoke(): RedirectResponse
	{
		return new RedirectResponse($this->urls->generate('settings_hosts'));
	}
}
