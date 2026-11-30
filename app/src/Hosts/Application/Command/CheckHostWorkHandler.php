<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\AsWorkHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Time\Clock;

/**
 * Hosts, Application: does CheckHostWork through CheckHostCommand, which records the result and
 * ends the check. Should the check itself fail (not the host's answer: that is a result), the
 * failure is recorded as the check's result, so the page following it never waits forever, and
 * thrown again, for the `failed` transport.
 */
#[AsWorkHandler]
final readonly class CheckHostWorkHandler
{
	public function __construct(
		private CommandBus $commands,
		private HostRepository $hosts,
		private Clock $clock,
	) {
	}

	public function __invoke(CheckHostWork $work): void
	{
		try {
			$this->commands->dispatch(new CheckHostCommand($work->host));
		} catch (HostNotReady) {
			// The host was removed since: nothing to check.
		} catch (\Throwable $failure) {
			$host = $this->hosts->findByKey(HostKey::fromString($work->host));
			if (null !== $host) {
				$host->recordCheck(false, 'The check could not run: '.$failure->getMessage(), $this->clock->now());
				$this->hosts->save($host);
			}

			throw $failure;
		}
	}
}
