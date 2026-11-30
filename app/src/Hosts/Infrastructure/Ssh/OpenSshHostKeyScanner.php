<?php

declare(strict_types=1);

namespace App\Hosts\Infrastructure\Ssh;

use App\Hosts\Application\Port\HostKeyScanner;
use App\Hosts\Application\Port\ScannedHostKey;
use Symfony\Component\Process\Process;

/**
 * Hosts, Infrastructure: asks a machine for its ed25519 host key with ssh-keyscan and computes
 * its fingerprint with ssh-keygen, the same form `ssh-keygen -lf` prints on the machine itself.
 */
final readonly class OpenSshHostKeyScanner implements HostKeyScanner
{
	public function scan(string $address, int $port): ScannedHostKey
	{
		$scan = new Process(['ssh-keyscan', '-T', '10', '-t', 'ed25519', '-p', (string) $port, $address]);
		$scan->run();
		$line = '';
		foreach (explode("\n", $scan->getOutput()) as $candidate) {
			if (1 === preg_match('/^\S+ (ssh-ed25519 [A-Za-z0-9+\/]+=*)$/D', trim($candidate), $match)) {
				$line = $match[1];
				break;
			}
		}
		if ('' === $line) {
			throw new \RuntimeException('The machine at '.$address.':'.$port.' did not answer with an SSH key.');
		}
		$fingerprint = new Process(['ssh-keygen', '-l', '-E', 'sha256', '-f', '-']);
		$fingerprint->setInput($line."\n");
		$fingerprint->mustRun();
		if (1 !== preg_match('/(SHA256:[A-Za-z0-9+\/]{43})/', $fingerprint->getOutput(), $match)) {
			throw new \RuntimeException('Could not compute the fingerprint of the key the machine answered with.');
		}

		return new ScannedHostKey($line, $match[1]);
	}
}
