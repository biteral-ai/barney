<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

/**
 * Shared kernel, Domain: what was asked for does not exist, or is outside the current project.
 *
 * The two cases are deliberately the same exception: an item of another project must be
 * indistinguishable from an item that does not exist.
 */
final class NotFound extends DomainException
{
}
