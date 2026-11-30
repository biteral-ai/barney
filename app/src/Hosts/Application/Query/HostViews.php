<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

use App\Hosts\Domain\Host\Host;

/**
 * Hosts, Application: turns a host into its read model.
 */
final class HostViews
{
	public static function of(Host $host): HostView
	{
		return new HostView(
			$host->id()->toString(),
			$host->key()->value,
			$host->name(),
			$host->address(),
			$host->port(),
			$host->user(),
			$host->authorizedKeysLine(),
			$host->pinnedFingerprint(),
			$host->lastCheckAt(),
			$host->lastCheckOk(),
			$host->lastCheckReport(),
			$host->image(),
			$host->checkingSince(),
		);
	}
}
