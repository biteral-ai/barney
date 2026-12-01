<?php

declare(strict_types=1);

namespace App\Access\Presentation\Twig;

use App\Access\Application\Port\SecondStep;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Access, Presentation: the popup in which a signed-in person confirms who they are before a form
 * that could hand Barney over or lose data is sent (ConfirmIdentityCommand): the authenticator's
 * code, or the password on an installation that asks for none. The controller reads
 * `confirm_code` and `confirm_password`.
 */
#[AsTwigComponent('Access:Confirm', template: 'components/Access/Confirm.html.twig')]
final class Confirm
{
	/** The panel of a switch the fields sit in, when a form repeats them in each. */
	public ?string $panel = null;

	/** What the confirmed action does, said in the popup above the field (what goes for good). */
	public ?string $text = null;

	public function __construct(private readonly SecondStep $secondStep)
	{
	}

	public function codeRequired(): bool
	{
		return $this->secondStep->isRequired();
	}
}
