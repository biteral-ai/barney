<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

/**
 * Hosts, Application: a Docker command on a work host that keeps writing, read without waiting.
 */
interface DockerStream
{
	/**
	 * What it wrote since the last read; empty when nothing new arrived. Never waits.
	 */
	public function read(): string;

	public function isOpen(): bool;

	/**
	 * Why it ended, in the command's own words, once it is no longer open.
	 */
	public function failure(): string;

	/**
	 * Stops the command. Safe to call more than once.
	 */
	public function close(): void;
}
