<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\AsWorkHandler;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: does one queued step of an environment, in the worker.
 *
 * The output is kept on the environment as it comes, at most every two seconds, so the page
 * following the step shows it live; whatever happens, the environment is marked free at the end.
 * A failure is recorded by the step itself (EnvironmentSteps), never thrown back to the queue: the
 * owner sees it and starts the step again.
 */
#[AsWorkHandler]
final readonly class EnvironmentStepWorkHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private EnvironmentSteps $steps,
		private Clock $clock,
	) {
	}

	public function __invoke(EnvironmentStepWork $work): void
	{
		$environment = $this->step->environmentOf($work->project);
		$lastSaved = 0.0;
		$heard = function (string $output) use ($environment, &$lastSaved): void {
			$environment->heard($output, $this->clock->now());
			if (microtime(true) - $lastSaved >= 2.0) {
				$this->step->save($environment);
				$lastSaved = microtime(true);
			}
		};

		try {
			match ($work->step) {
				EnvironmentSteps::CREATE => $this->steps->create($environment, $heard),
				EnvironmentSteps::CLONE => $this->steps->clone($environment, $heard),
				EnvironmentSteps::SETUP, EnvironmentSteps::START, EnvironmentSteps::STOP => $this->steps->run($environment, $work->step, $heard),
				default => throw new \InvalidArgumentException('Unknown step "'.$work->step.'".'),
			};
		} catch (DomainException|\RuntimeException|\InvalidArgumentException $failure) {
			if (null === $environment->lastFailure()) {
				$environment->failed($failure->getMessage(), $this->clock->now());
			}
		} finally {
			$environment->end();
			$this->step->save($environment);
		}
	}
}
