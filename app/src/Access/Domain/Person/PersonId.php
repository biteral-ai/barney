<?php

declare(strict_types=1);

namespace App\Access\Domain\Person;

use App\Shared\Domain\Identifier\Uuid;

/**
 * Access, Domain: the id of a person who may sign in to Lenny.
 */
final class PersonId extends Uuid
{
}
