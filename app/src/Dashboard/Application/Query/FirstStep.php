<?php

declare(strict_types=1);

namespace App\Dashboard\Application\Query;

/**
 * Dashboard, Application: one of the first steps (FirstStepsView).
 *
 * `name` is host, provider, project, ready or job; `state` done, current or todo. `situation`
 * says more about a step not done yet, for its hint: a host added but not prepared yet
 * (`preparing`) or whose check `failed`; a project being
 * prepared (`busy`), whose last step `failed`, or ready with `noProvider`. What the step points
 * at, when there is one: the host's key, the project's key and id.
 */
final readonly class FirstStep
{
	public function __construct(
		public string $name,
		public string $state,
		public ?string $situation = null,
		public ?string $hostKey = null,
		public ?string $projectKey = null,
		public ?string $projectId = null,
	) {
	}
}
