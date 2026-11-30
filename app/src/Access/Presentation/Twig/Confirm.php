<?php

declare(strict_types=1);

namespace App\Access\Presentation\Twig;

use App\Access\Application\Port\SecondStep;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Access, Presentation: the fields with which a signed-in person confirms who they are inside a
 * form that could hand Barney over (ConfirmIdentityCommand): the password, and the authenticator's
 * code unless the installation asks for none. The controller reads `confirm_password` and
 * `confirm_code`.
 */
#[AsTwigComponent('Access:Confirm', template: 'components/Access/Confirm.html.twig')]
final class Confirm
{
	/** The panel of a switch the fields sit in, when a form repeats them in each. */
	public ?string $panel = null;

	public function __construct(private readonly SecondStep $secondStep)
	{
	}

	public function codeRequired(): bool
	{
		return $this->secondStep->isRequired();
	}
}
