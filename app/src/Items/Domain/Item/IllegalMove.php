<?php

declare(strict_types=1);

namespace App\Items\Domain\Item;

use App\Shared\Domain\Exception\DomainException;

/**
 * Items, Domain: a move the item's life does not allow, such as building what was never
 * approved, or handing a shipped item to someone.
 */
final class IllegalMove extends DomainException
{
	public static function phase(Phase $from, Phase $to): self
	{
		return new self('An item cannot move from '.$from->value.' to '.$to->value.'.');
	}

	public static function turn(Phase $phase, Turn $turn): self
	{
		return new self('An item in '.$phase->value.' cannot wait for '.$turn->value.'.');
	}
}
