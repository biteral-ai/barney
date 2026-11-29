<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application: the figures of a set of containers, arriving about once a second,
 * read without waiting.
 */
interface ContainerFeed
{
	/**
	 * The newest complete reading of every container since the last call, or null when none arrived.
	 *
	 * @return list<ContainerReading>|null
	 */
	public function readings(): ?array;

	public function isOpen(): bool;

	/**
	 * Why it ended, once it is no longer open.
	 */
	public function failure(): string;

	public function close(): void;
}
