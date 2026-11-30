<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

/**
 * Hosts, Application: the one short line the owner runs as root on a new work host, once.
 *
 * The script itself is `app/scripts/prepare-host.sh` in Barney's repository (what it installs and
 * refuses is written there). The line pipes it from the repository's main branch on GitHub into
 * bash with the host's unix user and Barney's public key (its base64 part; the script writes the
 * restricted `authorized_keys` line). Unchecked, by the owner's choice (2026-11-30): what runs as
 * root is whatever `main` holds at that moment, so whoever can push to the repository decides it.
 */
final class PreparationScript
{
	public const string URL = 'https://raw.githubusercontent.com/biteral-ai/barney/main/app/scripts/prepare-host.sh';
	public const string FILE = __DIR__.'/../../../../scripts/prepare-host.sh';

	public static function for(HostView $host): string
	{
		// Both are plain words (a unix user name, base64), checked again here: nothing to quote.
		if (1 !== preg_match('/^[a-z_][a-z0-9_-]{0,31}$/D', $host->user)
			|| 1 !== preg_match('/ ssh-ed25519 ([A-Za-z0-9+\/]+=*)( |$)/D', $host->authorizedKeysLine, $match)) {
			throw new \LogicException('Host '.$host->key.' has no plain user or no ed25519 key.');
		}

		return 'curl -fsSL '.self::URL.' | bash -s '.$host->user.' '.$match[1];
	}

	/**
	 * The line the owner runs as root on the machine to take Barney's access away once the host is
	 * removed: the `authorized_keys` line the script wrote, deleted. Docker, Sysbox and the unix
	 * user stay; they may serve something else.
	 */
	public static function revoke(HostView $host): string
	{
		// Checked as in for(): base64 holds no `#`, the sed address's delimiter.
		if (1 !== preg_match('/^[a-z_][a-z0-9_-]{0,31}$/D', $host->user)
			|| 1 !== preg_match('/ ssh-ed25519 ([A-Za-z0-9+\/]+=*)( |$)/D', $host->authorizedKeysLine, $match)) {
			throw new \LogicException('Host '.$host->key.' has no plain user or no ed25519 key.');
		}

		return "sed -i '\\#ssh-ed25519 ".$match[1]." barney#d' ~".$host->user.'/.ssh/authorized_keys';
	}
}
