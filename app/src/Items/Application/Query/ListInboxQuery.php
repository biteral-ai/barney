<?php

declare(strict_types=1);

namespace App\Items\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Items, Application: the Inbox of one project. Answers with an InboxView.
 */
final readonly class ListInboxQuery implements Query
{
	public function __construct(public string $projectId)
	{
	}
}
