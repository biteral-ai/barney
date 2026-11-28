<?php

declare(strict_types=1);

namespace App\Access\Presentation\Twig;

use App\Access\Application\Query\FindPersonQuery;
use App\Access\Application\Query\PersonView;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Access, Presentation: who is signed in, the left column's last entry (`<twig:Access:Me />`):
 * their image or initials and name, opening upwards to their profile, Appearance and signing out.
 * Template: templates/components/Access/Me.html.twig.
 */
#[AsTwigComponent('Access:Me', template: 'components/Access/Me.html.twig')]
final class Me
{
	public function __construct(
		private readonly QueryBus $queries,
		private readonly Security $security,
	) {
	}

	public function person(): ?PersonView
	{
		$user = $this->security->getUser();
		if (null === $user) {
			return null;
		}
		try {
			return $this->queries->ask(new FindPersonQuery($user->getUserIdentifier()), PersonView::class);
		} catch (DomainException) {
			return null;
		}
	}
}
