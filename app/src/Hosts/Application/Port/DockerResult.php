<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

/**
 * Hosts, Application: what one Docker command on a work host answered, or that it was cut: at
 * its time limit (`timedOut`) or because whoever followed it said so (`stopped`). Cutting ends
 * the client only: what it started on the host or in a container is the caller's to end.
 */
final readonly class DockerResult
{
	/** What a followed command's result keeps of each stream: its end. */
	public const int FOLLOWED_BYTES = 65536;

	/** The exit code of a command cut at its time limit, as `timeout` gives it. */
	public const int TIMED_OUT = 124;

	public function __construct(
		public int $exitCode,
		public string $output,
		public string $errorOutput,
		public bool $timedOut = false,
		public bool $stopped = false,
	) {
	}

	/**
	 * Whether it was cut before it ended, at its time limit or by its follower.
	 */
	public function cut(): bool
	{
		return $this->timedOut || $this->stopped;
	}

	public function succeeded(): bool
	{
		return 0 === $this->exitCode && !$this->cut();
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
