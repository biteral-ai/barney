<?php

declare(strict_types=1);

namespace App\Conversations\Presentation\Http;

use App\Access\Application\Query\FindPersonQuery;
use App\Access\Application\Query\PersonView;
use App\Conversations\Application\Command\PostMessageCommand;
use App\Projects\Application\Port\CurrentProject;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Conversations, Presentation: a person writes on a job of the current project. Back to the
 * job, where the agent's turn then shows as it runs.
 */
final readonly class PostMessageController
{
	public const string CSRF_ID = 'conversations.post';

	public function __construct(
		private CommandBus $commands,
		private QueryBus $queries,
		private CurrentProject $currentProject,
		private FormGuard $guard,
		private Security $security,
		private UrlGeneratorInterface $urls,
	) {
	}

	#[Route('/jobs/{id}/messages', name: 'conversations_post', methods: ['POST'])]
	public function __invoke(Request $request, string $id): RedirectResponse
	{
		$this->guard->check($request, self::CSRF_ID);
		$project = $this->currentProject->get() ?? throw new NotFoundHttpException('No project.');
		$email = (string) $this->security->getUser()?->getUserIdentifier();
		$name = $this->queries->ask(new FindPersonQuery($email), PersonView::class)->name;
		try {
			$this->commands->dispatch(new PostMessageCommand($project->id, $project->key, $id, $name, $request->request->getString('body'), $request->request->getString('effort'), $request->request->getString('model')));
		} catch (NotFound) {
			throw new NotFoundHttpException('No such job in this project.');
		} catch (DomainException|\InvalidArgumentException $refused) {
			$session = $request->getSession();
			if ($session instanceof FlashBagAwareSessionInterface) {
				$session->getFlashBag()->add('conversation', $refused->getMessage());
			}
		}

		return new RedirectResponse($this->urls->generate('jobs_show', ['id' => $id]).'#composer');
	}
}
