<?php

declare(strict_types=1);

namespace App\Conversations\Presentation\Http;

use App\Access\Application\Query\FindPersonQuery;
use App\Access\Application\Query\PersonView;
use App\Conversations\Application\Command\StartConversationCommand;
use App\Projects\Application\Port\CurrentProject;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Conversations, Presentation: a person starts a job of the current project by writing its first
 * message. On to the new job, where its title appears once suggested and Barney's turn runs.
 */
final readonly class StartConversationController
{
	public function __construct(
		private CommandBus $commands,
		private QueryBus $queries,
		private CurrentProject $currentProject,
		private FormGuard $guard,
		private Security $security,
		private UrlGeneratorInterface $urls,
		private TranslatorInterface $translator,
	) {
	}

	#[Route('/jobs', name: 'conversations_start', methods: ['POST'])]
	public function __invoke(Request $request): RedirectResponse
	{
		$this->guard->check($request, PostMessageController::CSRF_ID);
		$project = $this->currentProject->get() ?? throw new NotFoundHttpException('No project.');
		// The page was drawn for one project; another tab may have switched to another since. The
		// message goes to the project it was written for, or nowhere.
		if ($request->request->getString('project') !== $project->key) {
			$session = $request->getSession();
			if ($session instanceof FlashBagAwareSessionInterface) {
				$session->getFlashBag()->add('conversation', $this->translator->trans('job.new.other_project', ['project' => $project->name]));
			}

			return new RedirectResponse($this->urls->generate('jobs_new'));
		}
		$email = (string) $this->security->getUser()?->getUserIdentifier();
		$name = $this->queries->ask(new FindPersonQuery($email), PersonView::class)->name;
		try {
			$jobId = $this->commands->dispatch(new StartConversationCommand($project->id, $project->key, $name, $request->request->getString('body'), $request->request->getString('effort'), $request->request->getString('model')));
		} catch (\InvalidArgumentException $refused) {
			$session = $request->getSession();
			if ($session instanceof FlashBagAwareSessionInterface) {
				$session->getFlashBag()->add('conversation', $refused->getMessage());
			}

			return new RedirectResponse($this->urls->generate('jobs_new'));
		}
		\assert(\is_string($jobId));

		return new RedirectResponse($this->urls->generate('jobs_show', ['id' => $jobId]).'#composer');
	}
}
