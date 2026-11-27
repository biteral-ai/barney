<?php

declare(strict_types=1);

namespace App\Items\Presentation\Http;

use App\Items\Application\Query\InboxView;
use App\Items\Application\Query\ItemView;
use App\Items\Application\Query\ListInboxQuery;
use App\Items\Application\Query\ShowItemQuery;
use App\Items\Domain\Item\Phase;
use App\Projects\Application\Port\CurrentProject;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\NotFound;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * Items, Presentation: the Inbox, alone or with one of its items open.
 *
 * Everything shown is scoped to the current project (Projects' CurrentProject port): an item of
 * another project answers 404, exactly like an item that does not exist.
 */
final readonly class InboxController
{
	public function __construct(
		private QueryBus $queries,
		private CurrentProject $currentProject,
		private Environment $twig,
	) {
	}

	#[Route('/', name: 'items_inbox', methods: ['GET'])]
	public function inbox(): Response
	{
		return $this->render(null);
	}

	#[Route('/items/{id}', name: 'items_show', methods: ['GET'])]
	public function show(string $id): Response
	{
		return $this->render($id);
	}

	private function render(?string $itemId): Response
	{
		$project = $this->currentProject->get();
		if (null === $project) {
			return new Response($this->twig->render('items/no-project.html.twig'));
		}
		$item = null;
		if (null !== $itemId) {
			try {
				$item = $this->queries->ask(new ShowItemQuery($project->id, $itemId), ItemView::class);
			} catch (NotFound) {
				throw new NotFoundHttpException('No such item in this project.');
			}
		}

		return new Response($this->twig->render('items/inbox.html.twig', [
			'project' => $project,
			'inbox' => $this->queries->ask(new ListInboxQuery($project->id), InboxView::class),
			'item' => $item,
			'track' => array_map(static fn (Phase $phase): string => $phase->value, Phase::track()),
		]));
	}
}
