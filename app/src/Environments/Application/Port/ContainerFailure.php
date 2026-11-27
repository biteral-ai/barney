<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application: a step on the host did not work. The message is the host's own
 * account of why, to show the owner and keep on the environment.
 */
final class ContainerFailure extends \RuntimeException
{
}
