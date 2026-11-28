<?php

declare(strict_types=1);

namespace App\Conversations\Domain\Message;

/**
 * Conversations, Domain: who wrote a message: a person, or Barney's agent.
 */
enum Author: string
{
	case Person = 'person';
	case Barney = 'barney';
}
