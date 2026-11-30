<?php

declare(strict_types=1);

namespace App\Dashboard\Presentation\Twig;

use App\Dashboard\Application\Query\FirstStep;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Dashboard, Presentation: where a setup step's button is, for the setup steps in the left column
 * (FirstSteps) and the welcome on the dashboard (Welcome).
 */
final readonly class FirstStepLinks
{
	public function __construct(private UrlGeneratorInterface $urls)
	{
	}

	/** The page that does the step, or null for the last step (a form choosing the project). */
	public function href(FirstStep $step): ?string
	{
		return match ($step->name) {
			'host' => null === $step->hostKey ? $this->urls->generate('settings_hosts_new') : $this->urls->generate('settings_host', ['key' => $step->hostKey]),
			'provider' => $this->urls->generate('settings_providers_new'),
			'project' => $this->urls->generate('settings_projects_new'),
			'ready' => 'noProvider' === $step->situation ? $this->urls->generate('settings_providers') : (null === $step->projectKey ? null : $this->urls->generate('settings_project', ['key' => $step->projectKey])),
			default => null,
		};
	}
}
