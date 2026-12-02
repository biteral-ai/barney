<?php

declare(strict_types=1);

namespace App\Tests\Hosts\Infrastructure;

use App\Hosts\Infrastructure\Ssh\SshHostFiles;
use App\Shared\Application\Port\Secrets;
use PHPUnit\Framework\TestCase;

/**
 * Protects a removed host's private key: what Barney wrote on its disk to reach the host (the key
 * opened, its settings) is deleted with it, and nothing of another host goes with it.
 */
final class ARemovedHostsKeyIsDeletedTest extends TestCase
{
	public function testForgettingAHostDeletesItsFilesAndOnlyThose(): void
	{
		$folder = sys_get_temp_dir().'/barney-ssh-test-'.bin2hex(random_bytes(4));
		mkdir($folder.'/keys', 0o700, true);
		mkdir($folder.'/hosts', 0o700, true);
		$files = ['/keys/sarge', '/keys/sarge.known_hosts', '/keys/sarge.probe_known_hosts', '/hosts/sarge.conf', '/hosts/sarge.probe.conf'];
		$others = ['/keys/sarge-2', '/hosts/sarge-2.conf'];
		foreach ([...$files, ...$others] as $file) {
			file_put_contents($folder.$file, 'x');
		}

		new SshHostFiles(self::createStub(Secrets::class), $folder)->forget('sarge');

		foreach ($files as $file) {
			self::assertFileDoesNotExist($folder.$file);
		}
		foreach ($others as $file) {
			self::assertFileExists($folder.$file, 'Another host keeps its own');
			unlink($folder.$file);
		}
		rmdir($folder.'/keys');
		rmdir($folder.'/hosts');
		rmdir($folder);
	}

	public function testAKeyThatIsNotOneReachesNoFile(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		new SshHostFiles(self::createStub(Secrets::class), sys_get_temp_dir())->forget('../../etc/passwd');
	}
}
