<?php

declare(strict_types=1);

namespace App\Conversations\Infrastructure\Persistence;

use App\Conversations\Domain\Message\MessageId;
use App\Shared\Infrastructure\Doctrine\UuidType;

/**
 * Conversations, Infrastructure: the `message_id` column type.
 */
final class MessageIdType extends UuidType
{
	protected function idClass(): string
	{
		return MessageId::class;
	}
}
