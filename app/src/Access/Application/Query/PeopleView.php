<?php

declare(strict_types=1);

namespace App\Access\Application\Query;

/**
 * Access, Application read model: everyone who may sign in or has been invited.
 */
final readonly class PeopleView
{
	/**
	 * @param list<PersonView> $people
	 */
	public function __construct(public array $people)
	{
	}
}
