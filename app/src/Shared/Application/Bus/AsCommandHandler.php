<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Shared kernel, Application: marks a class as the handler of a command message on the command bus.
 *
 * This attribute is the one deliberate framework touch in the Application layer: buses are wired
 * through attributes on the handlers.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsCommandHandler extends AsMessageHandler
{
	public function __construct()
	{
		parent::__construct(bus: 'command.bus');
	}
}
