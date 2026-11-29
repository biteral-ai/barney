<?php

declare(strict_types=1);

namespace App\Hosts\Infrastructure\Ssh;

use App\Hosts\Application\Port\DockerResult;
use App\Hosts\Application\Port\DockerStream;
use Symfony\Component\Process\Process;

/**
 * Hosts, Infrastructure: a DockerStream over a started Symfony Process.
 *
 * What was read is cleared from the process, so a stream that writes for days holds no more than
 * one read's worth; only the end of its error output is kept, to say why it ended.
 */
final class ProcessDockerStream implements DockerStream
{
	private const int ERRORS_KEPT = 2000;

	private string $errors = '';

	public function __construct(private readonly Process $process)
	{
	}

	public function read(): string
	{
		$output = $this->process->getIncrementalOutput();
		$this->process->clearOutput();
		$this->errors = substr($this->errors.$this->process->getIncrementalErrorOutput(), -self::ERRORS_KEPT);
		$this->process->clearErrorOutput();

		return $output;
	}

	public function isOpen(): bool
	{
		return $this->process->isRunning();
	}

	public function failure(): string
	{
		if ($this->process->isRunning()) {
			return '';
		}
		$this->read();

		return new DockerResult((int) $this->process->getExitCode(), '', $this->errors)->failure();
	}

	public function close(): void
	{
		if ($this->process->isRunning()) {
			$this->process->stop(2);
		}
	}

	public function __destruct()
	{
		$this->close();
	}
}
