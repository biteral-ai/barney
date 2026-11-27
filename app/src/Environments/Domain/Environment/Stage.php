<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: how far an environment has come. Each stage needs the one before it.
 */
enum Stage: string
{
	/** Described, nothing exists on the host yet (or what exists is out of date). */
	case Configured = 'configured';
	/** The container runs, with its own Docker, and the deploy key exists. */
	case Created = 'created';
	/** The repository is cloned. */
	case Cloned = 'cloned';
	/** The project's own setup command ran successfully. */
	case Ready = 'ready';
}
