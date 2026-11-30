<?php

declare(strict_types=1);

namespace App\Jobs\Presentation\Http;

use App\Jobs\Application\JobForms;
use App\Jobs\Application\Query\JobView;
use App\Jobs\Application\Query\ShowJobQuery;
use App\Jobs\Domain\Job\Phase;
use App\Projects\Application\Port\CurrentProject;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\NotFound;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Jobs, Presentation: the screens of the current project's jobs: a new job (where the person writes
 * what Barney should work on), and one job open. With no project chosen both go to the dashboard,
 * where one is chosen (a new job before any project exists says how to add one).
 *
 * Everything shown is scoped to the current project (Projects' CurrentProject port): a job of
 * another project answers 404, exactly like a job that does not exist.
 */
final readonly class JobsController
{
	public const string CSRF_ID = JobForms::CSRF_ID;

	public function __construct(
		private QueryBus $queries,
		private CurrentProject $currentProject,
		private Environment $twig,
		private UrlGeneratorInterface $urls,
	) {
	}

	#[Route('/jobs/new', name: 'jobs_new', methods: ['GET'], priority: 1)]
	public function new(): Response
	{
		$project = $this->currentProject->get();
		if (null === $project) {
			if ([] === $this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects) {
				return new Response($this->twig->render('jobs/no-project.html.twig'));
			}

			return new RedirectResponse($this->urls->generate('home'));
		}

		return new Response($this->twig->render('jobs/new.html.twig', ['project' => $project]));
	}

	#[Route('/jobs/{id}', name: 'jobs_show', methods: ['GET'])]
	public function show(string $id): Response
	{
		$project = $this->currentProject->get();
		if (null === $project) {
			return new RedirectResponse($this->urls->generate('home'));
		}
		try {
			$job = $this->queries->ask(new ShowJobQuery($project->id, $id), JobView::class);
		} catch (NotFound) {
			throw new NotFoundHttpException('No such job in this project.');
		}

		return new Response($this->twig->render('jobs/show.html.twig', [
			'project' => $project,
			'job' => $job,
			'track' => array_map(static fn (Phase $phase): string => $phase->value, Phase::track()),
		]));
	}
}
