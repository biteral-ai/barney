<?php

declare(strict_types=1);

namespace App\Tests\Hosts\Application;

use App\Hosts\Application\Query\HostView;
use App\Hosts\Application\Query\PreparationScript;
use App\Hosts\Domain\Host\Host;
use PHPUnit\Framework\TestCase;

/**
 * Protects what a new host runs as root: one short line giving the script only plain words (the
 * user, the key's base64), and a script that refuses what it cannot serve before installing
 * anything, installs Sysbox only once its published checksum matches, and gives Barney's key no
 * more than the Hosts context allows it. The script is run for real in throwaway containers when
 * it changes (src/Hosts/CLAUDE.md).
 */
final class PreparationScriptTest extends TestCase
{
	public function testTheLinePipesTheScriptWithThePlainUserAndKey(): void
	{
		$line = PreparationScript::for($this->host('barney', 'restrict,command="docker system dial-stdio" ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOsK6IUj+c6F1J0pRL== barney@test'));

		self::assertSame('curl -fsSL '.PreparationScript::URL.' | bash -s barney AAAAC3NzaC1lZDI1NTE5AAAAIOsK6IUj+c6F1J0pRL==', $line);
	}

	public function testNothingButPlainWordsReachesTheShell(): void
	{
		$this->expectException(\LogicException::class);
		PreparationScript::for($this->host('barney; reboot', 'restrict ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAA barney@test'));
	}

	public function testTheScriptRefusesWhatItCannotServeBeforeInstallingAnythingAndChecksSysbox(): void
	{
		$script = (string) file_get_contents(PreparationScript::FILE);

		$firstInstall = strpos($script, 'apt-get');
		foreach (['uname -s)" = Linux', 'uname -m)" = x86_64', 'debian|ubuntu) ;;', '[[ $user =~ ^[a-z_][a-z0-9_-]{0,31}$ ]]', '[[ $key =~ ^AAAAC3NzaC1lZDI1NTE5[A-Za-z0-9+/]+=*$ ]]'] as $refusal) {
			$at = strpos($script, $refusal);
			self::assertNotFalse($at, $refusal);
			self::assertLessThan($firstInstall, $at, 'refused before anything is installed: '.$refusal);
		}
		$check = strpos($script, 'sha256sum -c --quiet || {');
		$install = strpos($script, 'apt-get install -y -q "$dir/$package"');
		self::assertNotFalse($check);
		self::assertNotFalse($install);
		self::assertLessThan($install, $check, 'Sysbox is installed only after its checksum matched');
		self::assertStringContainsString('key_line="restrict,command=\"'.Host::ALLOWED_COMMAND.'\" ssh-ed25519 $key barney"', $script, 'Barney\'s key may only talk to Docker');
		self::assertStringEndsWith("main \"\$@\" </dev/null\n", $script, 'read whole before it runs; nothing it runs reads the piped script');
	}

	private function host(string $user, string $keyLine): HostView
	{
		return new HostView('id', 'test', 'Test', '192.0.2.1', 22, $user, $keyLine, null, null, null, null);
	}
}
