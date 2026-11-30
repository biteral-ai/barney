<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Http;

use App\Access\Application\Command\ConfirmIdentityCommand;
use App\Environments\Application\Command\AddProjectWithEnvironmentCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\EnvironmentNotConfigured;
use App\Environments\Application\Command\EnvironmentSteps;
use App\Environments\Application\Command\StartEnvironmentStepCommand;
use App\Environments\Application\Command\SwitchProviderCommand;
use App\Environments\Application\Query\EnvironmentSummaries;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ListEnvironmentsQuery;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Hosts\Application\Query\HostsView;
use App\Hosts\Application\Query\ListHostsQuery;
use App\Projects\Application\Command\RemoveProjectCommand;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Projects\Application\Query\ProjectView;
use App\Providers\Application\Query\ListProvidersQuery;
use App\Providers\Application\Query\ProvidersView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\KeyFromName;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Environments, Presentation: Settings, Projects, and the wizard that brings a project to life:
 * describe it (repository, host, and the AI provider its agents use, one of those configured),
 * build its environment, add its deploy key, clone, confirm its setup and start commands (guessed
 * from the repository), set it up. Once built, its page switches it to another provider
 * (SwitchProviderCommand: the container rebuilt, the clone and setup kept;
 * docs/decisions/2026-11-30-providers-from-the-project.md), and removes the project, once the
 * person has confirmed who they are (RemoveProjectCommand: everything Barney holds of it, its
 * container removed from the host in the background). Every step on the host runs in the
 * worker; the page follows it live and shows whichever step it has reached.
 */
final readonly class ProjectsController
{
	public const string CSRF_ID = 'settings.projects';

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
		private Environment $twig,
		private TranslatorInterface $translator,
		private Security $security,
	) {
	}

	#[Route('/settings/projects', name: 'settings_projects', methods: ['GET'])]
	public function list(): Response
	{
		return $this->page(null, null, null, [], false);
	}

	/**
	 * The form that adds a project, behind the list's + (a section opens on its empty state).
	 */
	#[Route('/settings/new/projects', name: 'settings_projects_new', methods: ['GET', 'POST'])]
	public function add(Request $request): Response
	{
		$problem = null;
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			$key = KeyFromName::make($request->request->getString('name'), 'project', fn (string $key): bool => \in_array($key, array_map(static fn (ProjectView $project): string => $project->key, $this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects), true));
			try {
				$this->commands->dispatch(new AddProjectWithEnvironmentCommand($request->request->getString('name'), $this->description($request, $key)));

				return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]));
			} catch (DomainException|\InvalidArgumentException|\RuntimeException $refused) {
				$problem = $refused->getMessage();
			}
		}

		return $this->page(null, null, $problem, $request->request->all(), true);
	}

	#[Route('/settings/projects/{key}', name: 'settings_project', methods: ['GET', 'POST'])]
	public function project(Request $request, string $key): Response
	{
		try {
			$project = $this->queries->ask(new FindProjectByKeyQuery($key), ProjectView::class);
		} catch (NotFound) {
			throw new NotFoundHttpException('No such project.');
		}
		$problem = null;
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			try {
				$action = $request->request->getString('action');
				if ('describe' === $action) {
					return $this->describeAndBuild($request, $key);
				}
				if ('remove' === $action) {
					// Losing the clone, the jobs and their conversations: who asks is confirmed first.
					$this->commands->dispatch(new ConfirmIdentityCommand((string) $this->security->getUser()?->getUserIdentifier(), $request->request->getString('confirm_password'), $request->request->getString('confirm_code')));
					$this->commands->dispatch(new RemoveProjectCommand($key));

					return new RedirectResponse($this->urls->generate('settings_projects'));
				}
				if ('provider' === $action) {
					$this->commands->dispatch(new SwitchProviderCommand($key, $this->chosenProvider($request)));

					return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]));
				}
				if ('commands' === $action) {
					$current = $this->queries->ask(new ShowEnvironmentQuery($key), EnvironmentView::class);
					$this->commands->dispatch(new ConfigureEnvironmentCommand($key, $current->host, $current->repository, $current->packages, $current->limits, $this->text($request, 'setup'), $this->text($request, 'start'), $current->provider));
					$action = EnvironmentSteps::SETUP;
				}
				$this->commands->dispatch(new StartEnvironmentStepCommand($key, $action));

				return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]));
			} catch (DomainException|\InvalidArgumentException $refused) {
				$problem = $refused->getMessage();
			}
		}
		try {
			// A refresh redraws only the step (refresh_controller.js), not the container's state.
			$environment = $this->queries->ask(new ShowEnvironmentQuery($key, 'refresh' !== $request->headers->get('X-Requested-With')), EnvironmentView::class);
		} catch (EnvironmentNotConfigured) {
			$environment = null;
		}

		return $this->page($project, $environment, $problem, $request->request->all(), false);
	}

	/**
	 * Describes (or describes again) the project's environment and starts building it.
	 */
	private function describeAndBuild(Request $request, string $key): Response
	{
		$this->commands->dispatch($this->description($request, $key));
		$this->commands->dispatch(new StartEnvironmentStepCommand($key, EnvironmentSteps::CREATE));

		return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]));
	}

	/**
	 * The provider the form chose, which every project needs for its agents.
	 *
	 * @throws \InvalidArgumentException when none was chosen (none configured yet)
	 */
	private function chosenProvider(Request $request): string
	{
		return $this->text($request, 'provider') ?? throw new \InvalidArgumentException($this->translator->trans('settings.projects.needs_provider'));
	}

	/**
	 * The environment's description as the form gives it.
	 *
	 * @throws \InvalidArgumentException when no provider was chosen
	 */
	private function description(Request $request, string $key): ConfigureEnvironmentCommand
	{
		return new ConfigureEnvironmentCommand(
			$key,
			$request->request->getString('host'),
			$request->request->getString('repository'),
			$this->words($request, 'packages'),
			$this->words($request, 'limits'),
			$this->text($request, 'setup'),
			$this->text($request, 'start'),
			$this->chosenProvider($request),
		);
	}

	/**
	 * @param array<string, mixed> $form
	 */
	private function page(?ProjectView $project, ?EnvironmentView $environment, ?string $problem, array $form, bool $adding): Response
	{
		$hosts = [];
		foreach ($this->queries->ask(new ListHostsQuery(), HostsView::class)->hosts as $host) {
			$hosts[$host->key] = $host->name;
		}
		$providers = [];
		foreach ($this->queries->ask(new ListProvidersQuery(), ProvidersView::class)->providers as $provider) {
			$providers[$provider->key] = $provider->name;
		}

		return new Response($this->twig->render('settings/projects.html.twig', [
			'projects' => $this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects,
			'summaries' => $this->queries->ask(new ListEnvironmentsQuery(), EnvironmentSummaries::class)->byProject,
			'project' => $project,
			'adding' => $adding,
			'environment' => $environment,
			'hosts' => $hosts,
			'providers' => $providers,
			'problem' => $problem,
			'form' => $form,
		]));
	}

	private function text(Request $request, string $field): ?string
	{
		$value = trim($request->request->getString($field));

		return '' === $value ? null : $value;
	}

	/**
	 * @return list<string>
	 */
	private function words(Request $request, string $field): array
	{
		$words = preg_split('/[\s,]+/', $request->request->getString($field));

		return array_values(array_filter(false === $words ? [] : $words, static fn (string $word): bool => '' !== $word));
	}
}
