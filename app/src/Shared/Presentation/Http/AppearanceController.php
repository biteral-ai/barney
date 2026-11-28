<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * Shared kernel, Presentation: Settings, Appearance. The theme and the light or dark side, chosen
 * per browser (appearance_controller.js). Moves to the person's account once accounts hold
 * preferences.
 */
final readonly class AppearanceController
{
	/**
	 * Each theme and the sides it comes in.
	 */
	public const array THEMES = [
		'iris' => ['light', 'dark'],
		'github' => ['light', 'dark'],
		'solarized' => ['light', 'dark'],
		'dracula' => ['dark'],
		'nord' => ['dark'],
	];

	public function __construct(private Environment $twig)
	{
	}

	#[Route('/settings/appearance', name: 'settings_appearance', methods: ['GET'])]
	public function __invoke(): Response
	{
		return new Response($this->twig->render('settings/appearance.html.twig', ['themes' => self::THEMES]));
	}
}
