<?php

declare(strict_types=1);

namespace App\Conversations\Presentation\Http;

use App\Conversations\Application\Command\AgentBusy;
use App\Conversations\Application\Command\DiscardJobCommand;
use App\Jobs\Application\JobForms;
use App\Projects\Application\Port\CurrentProject;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Conversations, Presentation: deletes a job of the current project for good, with its
 * conversation, once the person has confirmed it. On to a new job; while Barney is still working on
 * it, back to the job with why not.
 */
final readonly class DiscardJobController
{
	public function __construct(
		private CommandBus $commands,
		private CurrentProject $currentProject,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
	) {
	}

	#[Route('/jobs/{id}/delete', name: 'jobs_delete', methods: ['POST'])]
	public function __invoke(Request $request, string $id): RedirectResponse
	{
		$this->guard->check($request, JobForms::CSRF_ID);
		$project = $this->currentProject->get() ?? throw new NotFoundHttpException('No project.');
		try {
			$this->commands->dispatch(new DiscardJobCommand($project->id, $id));
		} catch (NotFound) {
			throw new NotFoundHttpException('No such job in this project.');
		} catch (AgentBusy $busy) {
			$session = $request->getSession();
			if ($session instanceof FlashBagAwareSessionInterface) {
				$session->getFlashBag()->add('jobs', $busy->getMessage());
			}

			return new RedirectResponse($this->urls->generate('jobs_show', ['id' => $id]));
		}

		return new RedirectResponse($this->urls->generate('jobs_new'));
	}
}
