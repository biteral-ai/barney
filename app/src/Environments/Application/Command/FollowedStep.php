<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\StepFollower;
use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: follows one step while a worker does it. What the step prints is
 * kept on the environment and saved at most every two seconds, so the page shows it live; about
 * once a second the worker is marked alive, whether or not anything is printed, and every two
 * seconds it looks whether the owner asked the step to stop.
 */
final class FollowedStep implements StepFollower
{
	private const float SAVE_EVERY = 2.0;

	private const float LOOK_EVERY = 2.0;

	private float $savedAt = 0.0;

	private float $lookedAt = 0.0;

	private bool $stopped = false;

	/**
	 * @param (\Closure(string): void)|null $onOutput also given what the step prints (the console)
	 */
	public function __construct(
		private readonly Environment $environment,
		private readonly string $id,
		private readonly EnvironmentRepository $environments,
		private readonly Clock $clock,
		private readonly ?\Closure $onOutput = null,
	) {
	}

	public function heard(string $output): void
	{
		$this->environment->heard($this->id, $output, $this->clock->now());
		if (null !== $this->onOutput) {
			($this->onOutput)($output);
		}
		if (microtime(true) - $this->savedAt >= self::SAVE_EVERY) {
			$this->save();
		}
	}

	public function goesOn(): bool
	{
		if ($this->stopped) {
			return false;
		}
		$this->environment->alive($this->id, $this->clock->now());
		if (microtime(true) - $this->savedAt >= self::SAVE_EVERY) {
			$this->save();
		}
		if (microtime(true) - $this->lookedAt >= self::LOOK_EVERY) {
			$this->lookedAt = microtime(true);
			$this->stopped = $this->environments->stopAsked($this->environment);
		}

		return !$this->stopped;
	}

	/**
	 * Whether the owner stopped the step while it was followed.
	 */
	public function stopped(): bool
	{
		return $this->stopped;
	}

	private function save(): void
	{
		$this->environments->save($this->environment);
		$this->savedAt = microtime(true);
	}
}
