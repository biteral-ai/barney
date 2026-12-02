<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Http;

use App\Environments\Application\Command\AddProjectWithEnvironmentCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\EnvironmentSteps;
use App\Environments\Application\Command\StartEnvironmentStepCommand;
use App\Environments\Application\Query\ReadRepositoryQuery;
use App\Environments\Application\Query\RepositoryView;
use App\Environments\Domain\Environment\Environment as ProjectEnvironment;
use App\Projects\Application\Command\RemoveProjectCommand;
use App\Projects\Application\Command\RenameProjectCommand;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Projects\Application\Query\ProjectView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Identifier\KeyFromName;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Environments, Presentation: Settings, Projects: the list, adding a project (its repository, its
 * host and the AI provider its agents use; it is called after its repository and its environment
 * starts building at once), its page, its name, and its removal (once confirmed in the page's
 * dialog: everything Barney holds of it, its container removed from the host in the background).
 *
 * The page is a wizard until the project is ready (the steps, what the current one needs, its
 * action in the pane's foot), then its settings in tabs
 * (docs/decisions/2026-12-01-guided-setup.md). What runs on the host is ProjectStepsController's;
 * what the owner chooses for it (commands, private files, services, provider) is
 * ProjectSettingsController's.
 */
final readonly class ProjectsController
{
	public const string CSRF_ID = ProjectPage::CSRF_ID;

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
		private TranslatorInterface $translator,
		private ProjectPage $page,
	) {
	}

	#[Route('/settings/projects', name: 'settings_projects', methods: ['GET'])]
	public function list(): Response
	{
		return $this->page->render(null, null, null, [], false);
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
			try {
				// Called after its repository; renamed on its page if the owner wants another name.
				$name = $this->queries->ask(new ReadRepositoryQuery($request->request->getString('repository')), RepositoryView::class)->name;
				$taken = array_map(static fn (ProjectView $project): string => $project->key, $this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects);
				// Never the name of one of Barney's own containers on a work host.
				$key = KeyFromName::make($name, 'project', static fn (string $key): bool => \in_array($key, ProjectEnvironment::RESERVED_KEYS, true) || \in_array($key, $taken, true));
				$this->commands->dispatch(new AddProjectWithEnvironmentCommand($name, $this->description($request, $key)));

				return $this->page->back($key);
			} catch (DomainException|\InvalidArgumentException|\RuntimeException $refused) {
				$problem = $refused->getMessage();
			}
		}

		return $this->page->render(null, null, $problem, $request->request->all(), true);
	}

	#[Route('/settings/projects/{key}', name: 'settings_project', methods: ['GET'])]
	public function project(Request $request, string $key): Response
	{
		return $this->page->show($request, $this->page->project($key));
	}

	/**
	 * Describes the environment of a project that has none yet (one added from the console) and
	 * starts building it.
	 */
	#[Route('/settings/projects/{key}/environment', name: 'settings_project_environment', methods: ['POST'])]
	public function describe(Request $request, string $key): Response
	{
		$this->guard->check($request, self::CSRF_ID);
		$project = $this->page->project($key);
		try {
			$this->commands->dispatch($this->description($request, $key));
			$this->commands->dispatch(new StartEnvironmentStepCommand($key, EnvironmentSteps::CREATE));
		} catch (DomainException|\InvalidArgumentException $refused) {
			return $this->page->show($request, $project, $refused->getMessage());
		}

		return $this->page->back($key);
	}

	/**
	 * Gives the project another name (the page's name dialog); its key stays.
	 */
	#[Route('/settings/projects/{key}/name', name: 'settings_project_rename', methods: ['POST'])]
	public function rename(Request $request, string $key): Response
	{
		$this->guard->check($request, self::CSRF_ID);
		$project = $this->page->project($key);
		try {
			$this->commands->dispatch(new RenameProjectCommand($key, $request->request->getString('name')));
		} catch (\InvalidArgumentException $refused) {
			return $this->page->show($request, $project, $refused->getMessage());
		}

		return $this->page->back($key);
	}

	/**
	 * Removes the project, once confirmed (the page's dialog); refused, with why, while one of its
	 * turns is open or a step runs in its environment.
	 */
	#[Route('/settings/projects/{key}/remove', name: 'settings_project_remove', methods: ['POST'])]
	public function remove(Request $request, string $key): Response
	{
		$this->guard->check($request, self::CSRF_ID);
		$project = $this->page->project($key);
		try {
			$this->commands->dispatch(new RemoveProjectCommand($key));
		} catch (DomainException $refused) {
			return $this->page->show($request, $project, $refused->getMessage());
		}

		return new RedirectResponse($this->urls->generate('settings_projects'));
	}

	/**
	 * The environment's description as the form gives it.
	 *
	 * @throws \InvalidArgumentException when no provider was chosen
	 */
	private function description(Request $request, string $key): ConfigureEnvironmentCommand
	{
		$provider = trim($request->request->getString('provider'));
		if ('' === $provider) {
			throw new \InvalidArgumentException($this->translator->trans('settings.projects.needs_provider'));
		}
		$words = static function (string $field) use ($request): array {
			$split = preg_split('/[\s,]+/', $request->request->getString($field));

			return array_values(array_filter(false === $split ? [] : $split, static fn (string $word): bool => '' !== $word));
		};

		return new ConfigureEnvironmentCommand($key, $request->request->getString('host'), $request->request->getString('repository'), $words('packages'), $words('limits'), null, null, $provider);
	}
}
