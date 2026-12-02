<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Http;

use App\Environments\Application\Command\EnvironmentNotConfigured;
use App\Environments\Application\Query\EnvironmentSummaries;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ListEnvironmentsQuery;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Hosts\Application\Query\HostsView;
use App\Hosts\Application\Query\ListHostsQuery;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Projects\Application\Query\ProjectView;
use App\Providers\Application\Query\ListProvidersQuery;
use App\Providers\Application\Query\ProvidersView;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\NotFound;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Environments, Presentation: what the controllers of Settings, Projects share: finding the
 * project an address names (or answering that there is none), drawing its page with the problem an
 * action met, and going back to it once an action is done. One page, `settings/projects.html.twig`;
 * every form on it carries the token CSRF_ID.
 */
final readonly class ProjectPage
{
	public const string CSRF_ID = 'settings.projects';

	/** The page's tabs once the project is ready, its address's `tab` (the first, the default, has none). */
	public const string TAB_DEV = 'dev';
	public const string TAB_FILES = 'files';
	public const string TAB_SERVICES = 'services';
	public const string TAB_PROVIDER = 'provider';
	public const array TABS = [self::TAB_DEV, self::TAB_FILES, self::TAB_SERVICES, self::TAB_PROVIDER];

	public function __construct(
		private QueryBus $queries,
		private UrlGeneratorInterface $urls,
		private Environment $twig,
	) {
	}

	/**
	 * @throws NotFoundHttpException
	 */
	public function project(string $key): ProjectView
	{
		try {
			return $this->queries->ask(new FindProjectByKeyQuery($key), ProjectView::class);
		} catch (NotFound) {
			throw new NotFoundHttpException('No such project.');
		}
	}

	public function environment(string $key): ?EnvironmentView
	{
		try {
			return $this->queries->ask(new ShowEnvironmentQuery($key), EnvironmentView::class);
		} catch (EnvironmentNotConfigured) {
			return null;
		}
	}

	/**
	 * Back to the project's page, on a tab and a part of it if given.
	 */
	public function back(string $key, ?string $tab = null, string $part = ''): RedirectResponse
	{
		return new RedirectResponse($this->urls->generate('settings_project', array_filter(['key' => $key, 'tab' => $tab], static fn (?string $value): bool => null !== $value)).('' === $part ? '' : '#'.$part));
	}

	/**
	 * The project's page, with the problem an action met. What was posted fills its forms again,
	 * but for what must never come back in a page.
	 */
	public function show(Request $request, ProjectView $project, ?string $problem = null, ?string $tab = null): Response
	{
		$posted = $request->request->all();
		unset($posted['privateFile'], $posted['confirm_code'], $posted['confirm_password']);

		return $this->render($project, $this->environment($project->key), $problem, $posted, false, $tab ?? $request->query->getString('tab'));
	}

	/**
	 * @param array<string, mixed> $form
	 */
	public function render(?ProjectView $project, ?EnvironmentView $environment, ?string $problem, array $form, bool $adding, string $tab = self::TAB_DEV): Response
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
}
