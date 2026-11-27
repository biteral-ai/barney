<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

/**
 * Shared kernel, Domain: the base of every business-rule violation.
 *
 * A domain exception means "the request breaks a rule", never "something broke": the
 * Presentation layer turns it into a message for the person, not into an error page.
 */
abstract class DomainException extends \DomainException
{
}
