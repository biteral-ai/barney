<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Http;

use App\Access\Application\Command\ConfirmIdentityCommand;
use App\Environments\Application\Command\AddMissingPackagesCommand;
use App\Environments\Application\Command\AddProjectWithEnvironmentCommand;
use App\Environments\Application\Command\ChooseCommandsCommand;
use App\Environments\Application\Command\ChooseServicesCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\EnvironmentNotConfigured;
use App\Environments\Application\Command\EnvironmentSteps;
use App\Environments\Application\Command\ForgetPrivateFileCommand;
use App\Environments\Application\Command\KeepPrivateFileCommand;
use App\Environments\Application\Command\StartEnvironmentStepCommand;
use App\Environments\Application\Command\SwitchProviderCommand;
use App\Environments\Application\Command\TrustHostKeyCommand;
use App\Environments\Application\Query\EnvironmentSummaries;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ListEnvironmentsQuery;
use App\Environments\Application\Query\ReadRepositoryQuery;
use App\Environments\Application\Query\RepositoryView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Hosts\Application\Query\HostsView;
use App\Hosts\Application\Query\ListHostsQuery;
use App\Projects\Application\Command\RemoveProjectCommand;
use App\Projects\Application\Command\RenameProjectCommand;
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
 * describe it (repository, host, and the AI provider its agents use, one of those configured; it
 * is called after its repository, and renamed from its page),
 * build its environment, add its deploy key, clone, choose its setup, start and stop commands
 * among the ways the repository offers or its own (ChooseCommandsCommand), set it up. Its page
 * holds tabs (docs/decisions/2026-12-01-project-tabs.md): Dev environment (the commands, and the
 * packages they need, added with a rebuild: AddMissingPackagesCommand) and AI provider (another
 * provider: SwitchProviderCommand, the container rebuilt, the clone and setup kept;
 * docs/decisions/2026-11-30-providers-from-the-project.md). The Dev environment tab also keeps the
 * project's private files (KeepPrivateFileCommand, ForgetPrivateFileCommand;
 * docs/decisions/2026-12-01-private-files.md): replacing one asks who the person is again. It removes the project, once the
 * person has confirmed in the page's dialog (RemoveProjectCommand: everything Barney holds of it,
 * its container removed from the host in the background). Every step on the host runs in the
 * worker; the page follows it live and shows whichever step it has reached.
 */
final readonly class ProjectsController
{
	public const string CSRF_ID = 'settings.projects';

	/** The project page's tabs, its address's `tab` (the first, the default, has none). */
	public const string TAB_DEV = 'dev';
	public const string TAB_SERVICES = 'services';
	public const string TAB_PROVIDER = 'provider';
	public const array TABS = [self::TAB_DEV, self::TAB_SERVICES, self::TAB_PROVIDER];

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
			try {
				// Called after its repository; renamed on its page if the owner wants another name.
				$name = $this->queries->ask(new ReadRepositoryQuery($request->request->getString('repository')), RepositoryView::class)->name;
				$key = KeyFromName::make($name, 'project', fn (string $key): bool => \in_array($key, array_map(static fn (ProjectView $project): string => $project->key, $this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects), true));
				$this->commands->dispatch(new AddProjectWithEnvironmentCommand($name, $this->description($request, $key)));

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
				if ('provider' === $action) {
					$this->commands->dispatch(new SwitchProviderCommand($key, $this->chosenProvider($request)));

					return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key, 'tab' => self::TAB_PROVIDER]));
				}
				if ('services' === $action) {
					$this->commands->dispatch($this->services($request, $key));

					return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key, 'tab' => self::TAB_SERVICES]));
				}
				if ('trust' === $action) {
					// The server's key whose fingerprint the owner compared: trusted, and the clone starts.
					$this->commands->dispatch(new TrustHostKeyCommand($key, $request->request->getString('fingerprint')));

					return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]));
				}
				if ('packages' === $action) {
					$this->commands->dispatch(new AddMissingPackagesCommand($key));

					return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]));
				}
				if ('commands' === $action) {
					$this->commands->dispatch(new ChooseCommandsCommand($key, $request->request->getString('from'), $this->text($request, 'setup'), $this->text($request, 'start'), $this->text($request, 'stop')));
					// Waiting for its setup, the commands are saved to be run; once ready, only saved.
					if ('cloned' !== $this->queries->ask(new ShowEnvironmentQuery($key, false), EnvironmentView::class)->stage) {
						return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]));
					}
					$action = EnvironmentSteps::SETUP;
				}
				$this->commands->dispatch(new StartEnvironmentStepCommand($key, $action));

				return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]));
			} catch (DomainException|\InvalidArgumentException $refused) {
				$problem = $refused->getMessage();
			}
		}

		return $this->projectPage($request, $project, $problem);
	}

	/**
	 * Gives the project another name (the page's name dialog); its key stays.
	 */
	#[Route('/settings/projects/{key}/name', name: 'settings_project_rename', methods: ['POST'])]
	public function rename(Request $request, string $key): Response
	{
		$this->guard->check($request, self::CSRF_ID);
		try {
			$project = $this->queries->ask(new FindProjectByKeyQuery($key), ProjectView::class);
		} catch (NotFound) {
			throw new NotFoundHttpException('No such project.');
		}
		try {
			$this->commands->dispatch(new RenameProjectCommand($key, $request->request->getString('name')));
		} catch (\InvalidArgumentException $refused) {
			return $this->projectPage($request, $project, $refused->getMessage());
		}

		return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]));
	}

	/**
	 * Keeps a private file of the project (Private files, in the Dev environment tab). Replacing
	 * one Barney keeps already replaces a secret: the person confirms who they are first
	 * (Access:Confirm in its form). The contents never come back in the page.
	 */
	#[Route('/settings/projects/{key}/files', name: 'settings_project_files', methods: ['POST'])]
	public function keepFile(Request $request, string $key): Response
	{
		$this->guard->check($request, self::CSRF_ID);
		$project = $this->projectOf($key);
		try {
			$path = trim($request->request->getString('path'));
			foreach ($this->queries->ask(new ShowEnvironmentQuery($key, false), EnvironmentView::class)->files as $file) {
				if ($path === $file['path'] && null !== $file['savedAt']) {
					$this->commands->dispatch(new ConfirmIdentityCommand((string) $this->security->getUser()?->getUserIdentifier(), $request->request->getString('confirm_password'), $request->request->getString('confirm_code')));
				}
			}
			// A text area sends its lines ended as a browser does (CRLF); the file has them as typed.
			$this->commands->dispatch(new KeepPrivateFileCommand($key, $path, str_replace("\r\n", "\n", $request->request->getString('privateFile'))));
		} catch (DomainException|\InvalidArgumentException $refused) {
			$request->request->remove('privateFile');

			return $this->projectPage($request, $project, $refused->getMessage());
		}

		return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]).'#private-files');
	}

	/**
	 * Stops keeping a private file (`path` in the address), once confirmed in the page's dialog.
	 */
	#[Route('/settings/projects/{key}/files/remove', name: 'settings_project_file_remove', methods: ['POST'])]
	public function forgetFile(Request $request, string $key): Response
	{
		$this->guard->check($request, self::CSRF_ID);
		$project = $this->projectOf($key);
		try {
			$this->commands->dispatch(new ForgetPrivateFileCommand($key, $request->query->getString('path')));
		} catch (DomainException|\InvalidArgumentException $refused) {
			return $this->projectPage($request, $project, $refused->getMessage());
		}

		return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]).'#private-files');
	}

	/**
	 * @throws NotFoundHttpException
	 */
	private function projectOf(string $key): ProjectView
	{
		try {
			return $this->queries->ask(new FindProjectByKeyQuery($key), ProjectView::class);
		} catch (NotFound) {
			throw new NotFoundHttpException('No such project.');
		}
	}

	/**
	 * Removes the project, once confirmed (the page's dialog); refused, with why, while one of its
	 * turns is open or a step runs in its environment.
	 */
	#[Route('/settings/projects/{key}/remove', name: 'settings_project_remove', methods: ['POST'])]
	public function remove(Request $request, string $key): Response
	{
		$this->guard->check($request, self::CSRF_ID);
		try {
			$project = $this->queries->ask(new FindProjectByKeyQuery($key), ProjectView::class);
		} catch (NotFound) {
			throw new NotFoundHttpException('No such project.');
		}
		try {
			$this->commands->dispatch(new RemoveProjectCommand($key));
		} catch (DomainException $refused) {
			return $this->projectPage($request, $project, $refused->getMessage());
		}

		return new RedirectResponse($this->urls->generate('settings_projects'));
	}

	/**
	 * A project's page, with the problem an action met.
	 */
	private function projectPage(Request $request, ProjectView $project, ?string $problem): Response
	{
		try {
			// A refresh redraws only the step (refresh_controller.js), not the container's state.
			$environment = $this->queries->ask(new ShowEnvironmentQuery($project->key, 'refresh' !== $request->headers->get('X-Requested-With')), EnvironmentView::class);
		} catch (EnvironmentNotConfigured) {
			$environment = null;
		}

		return $this->page($project, $environment, $problem, $request->request->all(), false, $request->query->getString('tab'));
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
	 * The services tab's form: each service's switch, names and HTTPS, one to add (its row filled),
	 * one added before to take away (its button), and whether to apply it now (Save and rebuild).
	 *
	 * @throws \InvalidArgumentException a port that is not a number
	 */
	private function services(Request $request, string $key): ChooseServicesCommand
	{
		$choices = [];
		foreach ($request->request->all('services') as $row) {
			if (\is_array($row) && \is_string($row['key'] ?? null)) {
				$choices[$row['key']] = ['exposed' => '1' === ($row['exposed'] ?? null), 'names' => self::split(self::posted($row, 'names')), 'secure' => '1' === ($row['secure'] ?? null)];
			}
		}
		$new = $request->request->all('new');
		$name = trim(self::posted($new, 'name'));
		$added = null;
		if ('' !== $name) {
			$port = trim(self::posted($new, 'port'));
			if (1 !== preg_match('/^[0-9]{1,5}$/D', $port)) {
				throw new \InvalidArgumentException($this->translator->trans('settings.projects.services.port_number'));
			}
			$added = ['name' => strtolower($name), 'port' => (int) $port, 'names' => self::split(self::posted($new, 'names')), 'secure' => '1' === ($new['secure'] ?? null)];
		}
		$do = $request->request->getString('do');
		$removed = str_starts_with($do, 'remove:') ? [substr($do, 7)] : [];

		return new ChooseServicesCommand($key, $choices, $added, $removed, 'save' === $do);
	}

	/**
	 * One text field of a group the form posted (`services[0][names]`), empty when absent.
	 *
	 * @param array<mixed> $group
	 */
	private static function posted(array $group, string $field): string
	{
		return \is_string($group[$field] ?? null) ? $group[$field] : '';
	}

	/**
	 * @return list<string>
	 */
	private static function split(string $words): array
	{
		$split = preg_split('/[\s,]+/', $words);

		return array_values(array_filter(false === $split ? [] : $split, static fn (string $word): bool => '' !== $word));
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
	private function page(?ProjectView $project, ?EnvironmentView $environment, ?string $problem, array $form, bool $adding, string $tab = self::TAB_DEV): Response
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
			'tab' => \in_array($tab, self::TABS, true) ? $tab : self::TAB_DEV,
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
		return self::split($request->request->getString($field));
	}
}
