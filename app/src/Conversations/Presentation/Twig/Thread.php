<?php

declare(strict_types=1);

namespace App\Conversations\Presentation\Twig;

use App\Conversations\Application\Query\ThreadQuery;
use App\Conversations\Application\Query\ThreadView;
use App\Conversations\Presentation\Http\PostMessageController;
use App\Runs\Application\Query\ItemTurnsQuery;
use App\Runs\Application\Query\ItemTurnsView;
use App\Shared\Application\Bus\QueryBus;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Conversations, Presentation: an item's conversation: the messages, the agent's turn while it
 * runs (refreshing itself until it ends), and the box to write in.
 */
#[AsTwigComponent('Conversations:Thread', template: 'components/Conversations/Thread.html.twig')]
final class Thread
{
	public const string CSRF_ID = PostMessageController::CSRF_ID;

	public string $projectId = '';

	public string $itemId = '';

	private ?ThreadView $thread = null;

	private ?ItemTurnsView $turns = null;

	public function __construct(private readonly QueryBus $queries)
	{
	}

	public function thread(): ThreadView
	{
		return $this->thread ??= $this->queries->ask(new ThreadQuery($this->projectId, $this->itemId), ThreadView::class);
	}

	public function turns(): ItemTurnsView
	{
		return $this->turns ??= $this->queries->ask(new ItemTurnsQuery($this->projectId, $this->itemId), ItemTurnsView::class);
	}
}
