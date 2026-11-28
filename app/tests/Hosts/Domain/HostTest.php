<?php

declare(strict_types=1);

namespace App\Tests\Hosts\Domain;

use App\Hosts\Domain\Host\Host;
use App\Hosts\Domain\Host\HostId;
use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostKeyAlreadyPinned;
use PHPUnit\Framework\TestCase;

/**
 * Protects what Barney's key may do on a work host (talk to Docker, nothing else) and that a
 * host's own SSH key is trusted once and never replaced.
 */
final class HostTest extends TestCase
{
	private const string PUBLIC_KEY = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIC006oj14AwCJbnoByYXiph1OxWX4qie209geTy7HNwd';

	public function testBarneysKeyMayOnlyTalkToDocker(): void
	{
		self::assertSame(
			'restrict,command="docker system dial-stdio" '.self::PUBLIC_KEY.' barney@sarge',
			$this->host()->authorizedKeysLine(),
		);
	}

	public function testTheHostsOwnKeyIsTrustedOnce(): void
	{
		$host = $this->host();
		$host->pinHostKey('ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIAAAA', 'SHA256:V5+T8xqGNKTe167dntp2V7HVH+67ljy/CZEOvNh1qi4');

		$this->expectException(HostKeyAlreadyPinned::class);
		$host->pinHostKey('ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIBBBB', 'SHA256:V5+T8xqGNKTe167dntp2V7HVH+67ljy/CZEOvNh1qi4');
	}

	public function testOnlyAnSshHostKeyCanBeTrusted(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->host()->pinHostKey("ssh-ed25519 AAAA\nbarney-host-x ssh-ed25519 BBBB", 'SHA256:V5+T8xqGNKTe167dntp2V7HVH+67ljy/CZEOvNh1qi4');
	}

	public function testAnAddressCannotCarrySshOptions(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		Host::register(HostId::generate(), HostKey::fromString('sarge'), 'Sarge', "sarge\n\tProxyCommand sh", 22, 'barney', 'secret', self::PUBLIC_KEY, new \DateTimeImmutable());
	}

	private function host(): Host
	{
		return Host::register(HostId::generate(), HostKey::fromString('sarge'), 'Sarge', '192.168.45.11', 22, 'barney', 'encrypted', self::PUBLIC_KEY, new \DateTimeImmutable());
	}
}
