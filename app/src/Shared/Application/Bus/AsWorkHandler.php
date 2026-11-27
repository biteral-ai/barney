<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Shared kernel, Application: marks the handler of a piece of long work (on the work bus).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsWorkHandler extends AsMessageHandler
{
	public function __construct()
	{
		parent::__construct(bus: 'work.bus');
	}
}
