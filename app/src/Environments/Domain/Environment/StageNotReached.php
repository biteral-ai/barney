<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

use App\Shared\Domain\Exception\DomainException;

/**
 * Environments, Domain: a step was asked for before the one it needs.
 */
final class StageNotReached extends DomainException
{
	public static function needs(Stage $needed, Stage $current): self
	{
		return new self('The environment must be '.$needed->value.' first; it is '.$current->value.'.');
	}
}
