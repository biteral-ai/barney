<?php

declare(strict_types=1);

namespace App\Access\Application\Query;

use App\Access\Domain\Person\Person;
use App\Access\Domain\Person\PersonRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Access, Application: handles ListPeopleQuery.
 */
#[AsQueryHandler]
final readonly class ListPeopleHandler
{
	public function __construct(private PersonRepository $people)
	{
	}

	public function __invoke(ListPeopleQuery $query): PeopleView
	{
		return new PeopleView(array_map(
			static fn (Person $person): PersonView => new PersonView($person->email()->value, $person->name(), $person->canSignIn(), $person->recoveryCodesLeft(), $person->createdAt(), $person->image()),
			$this->people->all(),
		));
	}
}
