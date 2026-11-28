<?php

declare(strict_types=1);

namespace App\Hosts\Infrastructure\Ssh;

use App\Hosts\Application\Port\KeyPair;
use App\Hosts\Application\Port\KeyPairs;
use Symfony\Component\Process\Process;

/**
 * Hosts, Infrastructure: key pairs made by OpenSSH's own ssh-keygen, in a private temporary
 * folder that is removed at once.
 */
final readonly class OpenSshKeyPairs implements KeyPairs
{
	public function generate(string $comment): KeyPair
	{
		$folder = sys_get_temp_dir().'/barney-key-'.bin2hex(random_bytes(8));
		if (!mkdir($folder, 0o700)) {
			throw new \RuntimeException('Could not make a private folder for a new key.');
		}
		$file = $folder.'/key';
		try {
			new Process(['ssh-keygen', '-q', '-t', 'ed25519', '-N', '', '-C', $comment, '-f', $file])->mustRun();
			$private = (string) file_get_contents($file);
			$public = trim((string) file_get_contents($file.'.pub'));
		} finally {
			@unlink($file);
			@unlink($file.'.pub');
			@rmdir($folder);
		}
		// The comment is not part of the key itself.
		$public = implode(' ', \array_slice(explode(' ', $public), 0, 2));

		return new KeyPair($private, $public);
	}
}
