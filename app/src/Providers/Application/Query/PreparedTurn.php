<?php

declare(strict_types=1);

namespace App\Providers\Application\Query;

/**
 * Providers, Application: a turn ready to start: the command, the files the program needs in the
 * turn's folder (relative paths, besides Barney's own), and the one environment variable that
 * carries the credential. The credential must be given to that one process only, through its
 * environment: never in a command line, a file, an image or a log.
 */
final readonly class PreparedTurn
{
	/**
	 * @param list<string>          $command
	 * @param array<string, string> $files
	 */
	public function __construct(
		public array $command,
		public array $files,
		public string $credentialVariable,
		#[\SensitiveParameter]
		public string $credential,
	) {
	}

	public function __debugInfo(): array
	{
		return ['command' => $this->command, 'files' => array_keys($this->files), 'credentialVariable' => $this->credentialVariable, 'credential' => '(hidden)'];
	}
}
