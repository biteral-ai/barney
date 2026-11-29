<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Docker;

use App\Environments\Application\Port\ContainerFeed;
use App\Hosts\Application\Port\DockerStream;

/**
 * Environments, Infrastructure: a ContainerFeed over a `docker stats` stream on a work host.
 */
final class DockerContainerFeed implements ContainerFeed
{
	private readonly DockerStatsFrames $frames;

	public function __construct(private readonly DockerStream $stream)
	{
		$this->frames = new DockerStatsFrames();
	}

	public function readings(): ?array
	{
		return $this->frames->add($this->stream->read());
	}

	public function isOpen(): bool
	{
		return $this->stream->isOpen();
	}

	public function failure(): string
	{
		return $this->stream->failure();
	}

	public function close(): void
	{
		$this->stream->close();
	}
}
