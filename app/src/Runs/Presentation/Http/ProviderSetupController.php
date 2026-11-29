<?php

declare(strict_types=1);

namespace App\Runs\Presentation\Http;

use App\Environments\Application\Command\SwitchProviderCommand;
use App\Environments\Application\Query\EnvironmentSummaries;
use App\Environments\Application\Query\EnvironmentSummary;
use App\Environments\Application\Query\ListEnvironmentsQuery;
use App\Hosts\Application\Query\HostsView;
use App\Hosts\Application\Query\ListHostsQuery;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Projects\Application\Query\ProjectView;
use App\Providers\Application\Command\SetProviderCredentialCommand;
use App\Providers\Application\Query\FindProviderQuery;
use App\Providers\Application\Query\ListProvidersQuery;
use App\Providers\Application\Query\ProvidersView;
use App\Providers\Application\Query\ProviderView;
use App\Runs\Application\Command\CheckProviderCommand;
use App\Runs\Application\Query\ProviderCheckQuery;
use App\Runs\Application\Query\ProviderCheckView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Runs, Presentation: the last steps of the wizard that adds a provider
 * (docs/decisions/2026-11-29-provider-wizard.md), after its name and key (Providers'
 * ProvidersController). Projects: the projects with an environment, ticked ones switch to the
 * provider (Environments rebuilds each container, keeping its clone and setup). Check: once the
 * first of them is rebuilt, the provider answers one short question there (CheckProviderCommand);
 * a credential it refuses can be replaced and checked again. Which projects were switched travels
 * in the address (`projects`), so the page shows their rebuilds and the check, following them
 * until they end (refresh_controller.js). Skipping, or a switch with no project, ends at the
 * provider's page.
 */
final readonly class ProviderSetupController
{
	public const string CSRF_ID = 'settings.providers.setup';

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
		private Environment $twig,
	) {
	}

	#[Route('/settings/providers/{key}/setup', name: 'settings_provider_setup', methods: ['GET', 'POST'])]
	public function __invoke(Request $request, string $key): Response
	{
		try {
			$provider = $this->queries->ask(new FindProviderQuery($key), ProviderView::class);
		} catch (DomainException) {
			throw new NotFoundHttpException('No such provider.');
		}
		$projects = $this->projects();
		$environments = $this->queries->ask(new ListEnvironmentsQuery(), EnvironmentSummaries::class)->byProject;
		$candidates = array_values(array_filter($projects, static fn (ProjectView $project): bool => isset($environments[$project->key])));
		$chosen = $this->chosen($request->query->getString('projects'), $candidates);
		$problem = null;

		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			try {
				return match ($request->request->getString('action')) {
					'install' => $this->install($key, $this->chosen(implode(',', array_filter($request->request->all('projects'), \is_string(...))), $candidates), $environments),
					'key' => $this->checkAgain($request, $key, $chosen, $environments),
					default => new RedirectResponse($this->urls->generate('settings_provider', ['key' => $key])),
				};
			} catch (DomainException|\InvalidArgumentException|\RuntimeException $refused) {
				$problem = $refused->getMessage();
			}
		}

		$response = new Response($this->twig->render('settings/provider-setup.html.twig', [
			'provider' => $provider,
			'providers' => $this->queries->ask(new ListProvidersQuery(), ProvidersView::class)->providers,
			'providerNames' => $this->providerNames(),
			'candidates' => $candidates,
			'chosen' => $chosen,
			'environments' => $environments,
			'hosts' => $this->hostNames(),
			'check' => $this->queries->ask(new ProviderCheckQuery($key), ProviderCheckView::class),
			'problem' => $problem,
		]));
		$response->headers->set('Cache-Control', 'no-store');

		return $response;
	}

	/**
	 * Switches each chosen project to the provider (a rebuild each), then queues the check in the
	 * first that has its repository cloned (a turn needs the clone).
	 *
	 * @param list<ProjectView>                 $chosen
	 * @param array<string, EnvironmentSummary> $environments
	 */
	private function install(string $key, array $chosen, array $environments): Response
	{
		if ([] === $chosen) {
			return new RedirectResponse($this->urls->generate('settings_provider', ['key' => $key]));
		}
		// Refused before any switch, so a busy environment never leaves the others half done.
		foreach ($chosen as $project) {
			if (null !== ($environments[$project->key]->activity ?? null)) {
				throw new \RuntimeException($project->name.' is busy with another step. Try again once it ends.');
			}
		}
		foreach ($chosen as $project) {
			$this->commands->dispatch(new SwitchProviderCommand($project->key, $key));
		}
		$checked = $this->checkable($chosen, $environments);
		if (null !== $checked) {
			$this->commands->dispatch(new CheckProviderCommand($key, $checked->id, $checked->key));
		}

		return new RedirectResponse($this->urls->generate('settings_provider_setup', ['key' => $key, 'projects' => implode(',', array_map(static fn (ProjectView $project): string => $project->key, $chosen))]));
	}

	/**
	 * Stores the credential typed after a refused check and checks again.
	 *
	 * @param list<ProjectView>                 $chosen
	 * @param array<string, EnvironmentSummary> $environments
	 */
	private function checkAgain(Request $request, string $key, array $chosen, array $environments): Response
	{
		$this->commands->dispatch(new SetProviderCredentialCommand($key, $request->request->getString('credentialKind'), $request->request->getString('credential')));
		$checked = $this->checkable($chosen, $environments);
		if (null !== $checked) {
			$this->commands->dispatch(new CheckProviderCommand($key, $checked->id, $checked->key));
		}

		return new RedirectResponse($this->urls->generate('settings_provider_setup', ['key' => $key, 'projects' => implode(',', array_map(static fn (ProjectView $project): string => $project->key, $chosen))]));
	}

	/**
	 * @param list<ProjectView>                 $chosen
	 * @param array<string, EnvironmentSummary> $environments
	 */
	private function checkable(array $chosen, array $environments): ?ProjectView
	{
		foreach ($chosen as $project) {
			if (\in_array($environments[$project->key]->stage ?? null, ['cloned', 'ready'], true)) {
				return $project;
			}
		}

		return null;
	}

	/**
	 * The projects named in `$keys` (comma separated), among those that can use a provider, in
	 * their order.
	 *
	 * @param list<ProjectView> $candidates
	 *
	 * @return list<ProjectView>
	 */
	private function chosen(string $keys, array $candidates): array
	{
		$wanted = array_filter(explode(',', $keys), static fn (string $key): bool => '' !== $key);

		return array_values(array_filter($candidates, static fn (ProjectView $project): bool => \in_array($project->key, $wanted, true)));
	}

	/**
	 * @return list<ProjectView>
	 */
	private function projects(): array
	{
		return $this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects;
	}

	/**
	 * @return array<string, string> provider names by key
	 */
	private function providerNames(): array
	{
		$names = [];
		foreach ($this->queries->ask(new ListProvidersQuery(), ProvidersView::class)->providers as $provider) {
			$names[$provider->key] = $provider->name;
		}

		return $names;
	}

	/**
	 * @return array<string, string> host names by id
	 */
	private function hostNames(): array
	{
		$names = [];
		foreach ($this->queries->ask(new ListHostsQuery(), HostsView::class)->hosts as $host) {
			$names[$host->id] = $host->name;
		}

		return $names;
	}
}
