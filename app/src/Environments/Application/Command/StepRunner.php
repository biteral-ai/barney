<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Diagnosis\Diagnosis;
use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Environments\Domain\Environment\Problem;
use App\Environments\Domain\Environment\ProblemKind;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: does one step of an environment to its end, and is the one place
 * that records how it went: a failure with the causes found for it (Diagnosis), or a success,
 * which clears the last failure. The worker runs the step a message carries (run()); the console
 * asks for a step and does it at once (now()).
 *
 * Only the step asked for is done: a message whose id is no longer the environment's step (it was
 * cancelled, or ended by the sweep) does nothing, and one the queue gives a second time (its
 * first worker went away mid-step) ends the step as failed instead of running it again.
 */
final readonly class StepRunner
{
	public function __construct(
		private EnvironmentStep $step,
		private EnvironmentSteps $steps,
		private StepStarter $starter,
		private EnvironmentRepository $environments,
		private Diagnosis $diagnosis,
		private Clock $clock,
	) {
	}

	/**
	 * Asks for the step and does it here. Answers why it failed, null when it went well.
	 *
	 * @param (\Closure(string): void)|null $onOutput given what the step prints as it comes
	 *
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws TurnRunning
	 * @throws \InvalidArgumentException an unknown step
	 */
	public function now(string $project, string $step, ?\Closure $onOutput = null): ?string
	{
		return $this->run($project, $step, $this->starter->begin($project, $step), $onOutput);
	}

	/**
	 * Does the step asked for under `$id`. Answers why it failed, null when it went well or when
	 * there was nothing to do.
	 *
	 * @param (\Closure(string): void)|null $onOutput
	 *
	 * @throws EnvironmentNotConfigured
	 */
	public function run(string $project, string $step, string $id, ?\Closure $onOutput = null): ?string
	{
		$environment = $this->step->environmentOf($project);
		if (!$environment->isStep($id)) {
			return null;
		}
		if (!$environment->take($id, $this->clock->now())) {
			// Given a second time: whoever took it first went away before its end.
			$this->steps->endLeftover($environment);
			$environment->finish($id, 'The worker doing this step stopped before it ended. Start it again.', [new Problem(ProblemKind::WorkerGone)], $this->clock->now());
			$this->step->save($environment);

			return $environment->lastFailure();
		}
		$this->step->save($environment);

		$follower = new FollowedStep($environment, $id, $this->environments, $this->clock, $onOutput);
		$failure = null;
		$problems = [];
		try {
			match ($step) {
				EnvironmentSteps::CREATE => $this->steps->create($environment, $follower),
				EnvironmentSteps::CLONE => $this->steps->clone($environment, $follower),
				EnvironmentSteps::SETUP, EnvironmentSteps::START, EnvironmentSteps::STOP => $this->steps->run($environment, $step, $follower),
				default => throw new \InvalidArgumentException('Unknown step "'.$step.'".'),
			};
		} catch (CommandFailed $failed) {
			$failure = $failed->getMessage();
			$problems = $this->diagnosis->of($step, $failed->run->output, $failed->run);
		} catch (DomainException|\RuntimeException|\InvalidArgumentException $failed) {
			$failure = $failed->getMessage();
			$problems = $this->diagnosis->of($step, $failure);
		} catch (\Throwable $error) {
			$failure = 'Barney failed while doing this step.';
			throw $error;
		} finally {
			if (null !== $failure && $follower->stopped()) {
				$failure = 'It was stopped.';
				$problems = [new Problem(ProblemKind::Stopped)];
			}
			$environment->finish($id, $failure, $problems, $this->clock->now());
			$this->step->save($environment);
		}

		return $failure;
	}
}
