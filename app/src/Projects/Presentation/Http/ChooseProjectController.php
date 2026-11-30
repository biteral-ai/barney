<?php

declare(strict_types=1);

namespace App\Projects\Presentation\Http;

use App\Projects\Application\Port\CurrentProject;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Projects, Presentation: switches the project the person is looking at, from the selector in
 * the navigation or a project on the dashboard. Goes to a new job, since a job open before
 * belongs to the old project; back to the dashboard when it was chosen there (`then`).
 */
final readonly class ChooseProjectController
{
	public const string CSRF_ID = 'projects.choose';

	public function __construct(
		private CurrentProject $current,
		private CsrfTokenManagerInterface $csrf,
		private UrlGeneratorInterface $urls,
	) {
	}

	#[Route('/projects/choose', name: 'projects_choose', methods: ['POST'])]
	public function __invoke(Request $request): RedirectResponse
	{
		if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, $request->request->getString('_token')))) {
			throw new BadRequestHttpException('The form expired. Reload the page and try again.');
		}
		try {
			$this->current->choose(ProjectId::fromString($request->request->getString('project')));
		} catch (NotFound|\InvalidArgumentException) {
			throw new NotFoundHttpException('No such project.');
		}

		return new RedirectResponse($this->urls->generate('dashboard' === $request->request->getString('then') ? 'dashboard' : 'jobs_new'));
	}
}
