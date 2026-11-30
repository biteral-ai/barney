<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

use App\Hosts\Application\Command\CheckHostHandler;
use App\Hosts\Application\Command\HostNotReady;
use App\Hosts\Application\Port\HostKeyScanner;
use App\Hosts\Application\Port\HostProbe;
use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use App\Shared\Application\Bus\AsQueryHandler;

/**
 * Hosts, Application: handles HostPreparationQuery. Scans the machine's SSH key, then asks its
 * Docker for its runtimes with Barney's key, trusting that scanned key for this one question: the
 * script has finished when Docker answers and offers Sysbox. The owner then trusts the key (the
 * page shows its fingerprint) and the host is checked as always.
 */
#[AsQueryHandler]
final readonly class HostPreparationHandler
{
	public const int TIMEOUT_SECONDS = 15;

	public function __construct(
		private HostRepository $hosts,
		private HostKeyScanner $scanner,
		private HostProbe $probe,
	) {
	}

	/**
	 * @throws HostNotReady
	 */
	public function __invoke(HostPreparationQuery $query): HostPreparation
	{
		$host = $this->hosts->findByKey(HostKey::fromString($query->host)) ?? throw HostNotReady::unknown($query->host);
		try {
			$scanned = $this->scanner->scan($host->address(), $host->port());
		} catch (\RuntimeException) {
			return new HostPreparation('unreachable');
		}

		$answer = $this->probe->probe($host, $scanned->key, ['info', '--format', '{{range $name, $runtime := .Runtimes}}{{$name}} {{end}}'], self::TIMEOUT_SECONDS);
		$ready = $answer->succeeded() && \in_array(CheckHostHandler::RUNTIME, explode(' ', trim($answer->output)), true);

		return new HostPreparation($ready ? 'ready' : 'waiting', $scanned);
	}
}
