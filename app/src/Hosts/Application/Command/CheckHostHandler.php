<?php

declare(strict_types=1);

namespace App\Hosts\Application\Command;

use App\Hosts\Application\Port\WorkHosts;
use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Hosts, Application: handles CheckHostCommand.
 *
 * A host can run environments when its Docker answers and offers the `sysbox-runc` runtime: an
 * environment runs its project's own Docker inside, which needs Sysbox to stay unprivileged
 * (docs/decisions/2026-11-27-project-containers.md).
 */
#[AsCommandHandler]
final readonly class CheckHostHandler
{
	public const string RUNTIME = 'sysbox-runc';

	public function __construct(
		private HostRepository $hosts,
		private WorkHosts $workHosts,
		private Clock $clock,
	) {
	}

	/**
	 * @throws HostNotReady
	 */
	public function __invoke(CheckHostCommand $command): HostCheck
	{
		$host = $this->hosts->findByKey(HostKey::fromString($command->host)) ?? throw HostNotReady::unknown($command->host);
		$answer = $this->workHosts->docker($host->id()->toString(), ['info', '--format', '{{.ServerVersion}}|{{.OperatingSystem}}|{{range $name, $runtime := .Runtimes}}{{$name}} {{end}}'], timeoutSeconds: 30);

		if (!$answer->succeeded()) {
			$check = new HostCheck(false, 'Docker did not answer: '.$answer->failure());
		} else {
			[$version, $system, $runtimes] = array_pad(explode('|', trim($answer->output), 3), 3, '');
			$hasRuntime = \in_array(self::RUNTIME, explode(' ', trim($runtimes)), true);
			$check = new HostCheck(
				$hasRuntime,
				'Docker '.$version.' on '.$system.'. '.($hasRuntime ? 'Sysbox is installed.' : 'Sysbox is missing: install it before creating environments here.'),
			);
		}
		$host->recordCheck($check->ok, $check->report, $this->clock->now());
		$this->hosts->save($host);

		return $check;
	}
}
