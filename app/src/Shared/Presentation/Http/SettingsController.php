<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Shared kernel, Presentation: the Settings entry in the navigation opens its first section. Each
 * section belongs to its own context (projects to Environments, hosts to Hosts, and so on).
 */
final readonly class SettingsController
{
	public function __construct(private UrlGeneratorInterface $urls)
	{
	}

	#[Route('/settings', name: 'settings', methods: ['GET'])]
	public function __invoke(): RedirectResponse
	{
		return new RedirectResponse($this->urls->generate('settings_projects'));
	}
}
