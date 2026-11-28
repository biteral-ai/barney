<?php

declare(strict_types=1);

namespace App\Access\Application\Query;

use App\Access\Domain\Person\EmailAddress;
use App\Access\Domain\Person\PersonRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Domain\Exception\NotFound;

/**
 * Access, Application: handles FindPersonQuery.
 */
#[AsQueryHandler]
final readonly class FindPersonHandler
{
	public function __construct(private PersonRepository $people)
	{
	}

	/**
	 * @throws NotFound
	 */
	public function __invoke(FindPersonQuery $query): PersonView
	{
		$person = $this->people->findByEmail(EmailAddress::fromString($query->email)) ?? throw new NotFound('No such person.');

		return new PersonView($person->email()->value, $person->name(), $person->canSignIn(), $person->recoveryCodesLeft(), $person->createdAt(), $person->image());
	}
}
