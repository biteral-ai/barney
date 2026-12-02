<?php

declare(strict_types=1);

namespace App\Conversations\Presentation\Http;

use App\Access\Application\Query\FindPersonQuery;
use App\Access\Application\Query\PersonView;
use App\Conversations\Application\Command\StartConversationCommand;
use App\Environments\Application\Command\EnvironmentNotConfigured;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Projects\Application\Port\CurrentProject;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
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
 * Conversations, Presentation: asks a project's agent why a step of its environment stopped,
 * when Barney found no cause it knows (docs/decisions/2026-12-01-saying-why.md): a job is opened
 * in the project with a message that says which step stopped and what it printed last, and asks
 * what is missing and what to change. Only on the person's asking (the button on the project's
 * page): it spends the provider's tokens. The agent reads the clone; it changes nothing.
 */
final readonly class AskAboutStepController
{
	/** What the message quotes of the step's output: its end. */
	private const int OUTPUT_CHARACTERS = 6000;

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

	#[Route('/jobs/about-step/{project}', name: 'conversations_ask_about_step', requirements: ['project' => '[a-z][a-z0-9-]{0,39}'], methods: ['POST'])]
	public function __invoke(Request $request, string $project): RedirectResponse
	{
		$this->guard->check($request, PostMessageController::CSRF_ID);
		try {
			$found = $this->queries->ask(new FindProjectByKeyQuery($project), ProjectView::class);
			$environment = $this->queries->ask(new ShowEnvironmentQuery($project), EnvironmentView::class);
		} catch (NotFound|EnvironmentNotConfigured) {
			throw new NotFoundHttpException('No such project.');
		}
		$back = new RedirectResponse($this->urls->generate('settings_project', ['key' => $project]));
		if (null === $environment->lastFailure) {
			return $back;
		}
		$email = (string) $this->security->getUser()?->getUserIdentifier();
		$body = $this->translator->trans('job.conversation.about_step.body', [
			'step' => $environment->lastFailureStep ?? 'setup',
			'failure' => $environment->lastFailure,
			'output' => mb_substr($environment->activityLog, -self::OUTPUT_CHARACTERS),
		]);
		try {
			$jobId = $this->commands->dispatch(new StartConversationCommand($found->id, $found->key, $this->queries->ask(new FindPersonQuery($email), PersonView::class)->name, $body));
		} catch (DomainException|\InvalidArgumentException $refused) {
			$session = $request->getSession();
			if ($session instanceof FlashBagAwareSessionInterface) {
				$session->getFlashBag()->add('conversation', $refused->getMessage());
			}

			return $back;
		}
		\assert(\is_string($jobId));
		// The job's page shows the current project's jobs: this one becomes it.
		$this->currentProject->choose(ProjectId::fromString($found->id));

		return new RedirectResponse($this->urls->generate('jobs_show', ['id' => $jobId]));
	}
}
