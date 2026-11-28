<?php

declare(strict_types=1);

namespace App\Hosts\Application\Query;

/**
 * Hosts, Application: what the owner runs as root on a new work host, once: create the unix user,
 * let it use Docker, and allow Barney's key to talk to Docker and nothing else. Safe to run again.
 * Docker and Sysbox are the host's own to install; the script says so when they are missing.
 */
final class PreparationScript
{
	public static function for(HostView $host): string
	{
		$user = $host->user;

		return implode("\n", [
			'command -v docker >/dev/null || { echo "Install Docker first: https://docs.docker.com/engine/install/"; exit 1; }',
			'docker info --format "{{json .Runtimes}}" | grep -q sysbox-runc || echo "Note: Sysbox is not installed yet; environments need it (https://github.com/nestybox/sysbox)."',
			'id '.$user.' >/dev/null 2>&1 || useradd --create-home --shell /bin/bash '.$user,
			'usermod -aG docker '.$user,
			'install -d -o '.$user.' -g '.$user.' -m 700 /home/'.$user.'/.ssh',
			'touch /home/'.$user.'/.ssh/authorized_keys',
			"grep -qxF '".$host->authorizedKeysLine."' /home/".$user."/.ssh/authorized_keys || echo '".$host->authorizedKeysLine."' >> /home/".$user.'/.ssh/authorized_keys',
			'chown '.$user.':'.$user.' /home/'.$user.'/.ssh/authorized_keys && chmod 600 /home/'.$user.'/.ssh/authorized_keys',
			'ssh-keygen -l -E sha256 -f /etc/ssh/ssh_host_ed25519_key.pub',
		]);
	}
}
