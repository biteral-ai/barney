<?php

declare(strict_types=1);

namespace App\Dashboard\Presentation\Twig;

use App\Dashboard\Application\Query\FirstStep;
use App\Dashboard\Application\Query\FirstStepsQuery;
use App\Dashboard\Application\Query\FirstStepsView;
use App\Shared\Application\Bus\QueryBus;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Dashboard, Presentation: the first steps to a working project, at the top of the left column
 * until the first job exists (`<twig:Dashboard:FirstSteps />`). Numbered; the current one opens to
 * what to do and where its button is, its title a link to that place; a done one folds to a line
 * with a tick. The last one, creating a job, chooses the ready project and opens a new job
 * (Projects' choose form). Template: templates/components/Dashboard/FirstSteps.html.twig.
 */
#[AsTwigComponent('Dashboard:FirstSteps', template: 'components/Dashboard/FirstSteps.html.twig')]
final class FirstSteps
{
	private ?FirstStepsView $view = null;

	public function __construct(
		private readonly QueryBus $queries,
		private readonly UrlGeneratorInterface $urls,
	) {
	}

	/**
	 * @return list<FirstStep>
	 */
	public function steps(): array
	{
		return ($this->view ??= $this->queries->ask(new FirstStepsQuery(), FirstStepsView::class))->steps;
	}

	public function done(): int
	{
		return \count(array_filter($this->steps(), static fn (FirstStep $step): bool => 'done' === $step->state));
	}

	/** Where the step's button is, or null for the last step (a form) and a project's + (in the column). */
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
