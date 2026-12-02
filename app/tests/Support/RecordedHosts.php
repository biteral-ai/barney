<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Hosts\Application\Port\DockerResult;
use App\Hosts\Application\Port\WorkHosts;

/**
 * Work hosts that keep every Docker command they are given and answer what a test says.
 */
final class RecordedHosts implements WorkHosts
{
	/** @var list<list<string>> */
	public array $calls = [];

	/**
	 * @param (\Closure(list<string>): DockerResult)|null $answer what each command answers; success with no output otherwise
	 */
	public function __construct(private readonly ?\Closure $answer = null)
	{
	}

	public function docker(string $hostId, array $arguments, ?string $input = null, int $timeoutSeconds = 120, ?callable $onOutput = null, array $environment = [], ?callable $goesOn = null): DockerResult
	{
		$this->calls[] = $arguments;

		return null === $this->answer ? new DockerResult(0, '', '') : ($this->answer)($arguments);
	}
}
