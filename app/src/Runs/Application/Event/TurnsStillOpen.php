<?php

declare(strict_types=1);

namespace App\Runs\Application\Event;

use App\Shared\Domain\Exception\DomainException;

/**
 * Runs, Application: the project cannot be removed while one of its turns is queued or running.
 */
final class TurnsStillOpen extends DomainException
{
	public static function in(string $projectKey): self
	{
		return new self('Barney is working on a job of '.$projectKey.': remove it once that turn ends.');
	}
}
