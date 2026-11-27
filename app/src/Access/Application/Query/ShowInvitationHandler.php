<?php

declare(strict_types=1);

namespace App\Access\Application\Query;

use App\Access\Domain\Person\InvitationNotValid;
use App\Access\Domain\Person\PersonRepository;
use App\Shared\Application\Bus\AsQueryHandler;
use App\Shared\Application\Port\Secrets;
use App\Shared\Domain\Time\Clock;

/**
 * Access, Application: handles ShowInvitationQuery.
 */
#[AsQueryHandler]
final readonly class ShowInvitationHandler
{
	public function __construct(
		private PersonRepository $people,
		private Secrets $secrets,
		private Clock $clock,
	) {
	}

	/**
	 * @throws InvitationNotValid
	 */
	public function __invoke(ShowInvitationQuery $query): InvitationView
	{
		$fingerprint = $this->secrets->fingerprint($query->token);
		$person = $this->people->findByInvitation($fingerprint);
		if (null === $person || !$person->hasValidInvitation($fingerprint, $this->clock->now())) {
			throw InvitationNotValid::create();
		}

		return new InvitationView($person->name(), $person->email()->value);
	}
}
