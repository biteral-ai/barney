<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

/**
 * Hosts, Application: what one Docker command on a work host answered.
 */
final readonly class DockerResult
{
	public function __construct(
		public int $exitCode,
		public string $output,
		public string $errorOutput,
	) {
	}

	public function succeeded(): bool
	{
		return 0 === $this->exitCode;
	}

	/**
	 * The command's own words for why it failed, short enough to show and store.
	 */
	public function failure(): string
	{
		$text = trim('' !== trim($this->errorOutput) ? $this->errorOutput : $this->output);

		return mb_substr('' === $text ? 'exit code '.$this->exitCode : $text, -1500);
	}
}
