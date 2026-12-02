<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\TurnsInProgress;
use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: the one way a step of an environment is asked for. It refuses a
 * rebuild or a setup while an agent's turn runs there, marks the step asked for under an id of
 * its own (refused while another is asked for or runs), and queues the work that carries that
 * id: nothing but that work can then report on the step or end it.
 */
final readonly class StepStarter
{
	public function __construct(
		private EnvironmentStep $step,
		private TurnsInProgress $turns,
		private WorkQueue $work,
		private Clock $clock,
	) {
	}

	/**
	 * Asks for the step and queues it. `$change` alters the environment in the same save (another
	 * provider, packages added, a server's key trusted), after the step is marked.
	 *
	 * @param (\Closure(Environment): void)|null $change
	 *
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws TurnRunning
	 * @throws DomainException           what `$change` refuses
	 * @throws \InvalidArgumentException an unknown step, or what `$change` refuses
	 */
	public function queue(string $project, string $step, ?\Closure $change = null): void
	{
		$this->work->queue(new EnvironmentStepWork($project, $step, $this->begin($project, $step, $change)));
	}

	/**
	 * Asks for the step without queueing it, for whoever does it at once (StepRunner::now()).
	 * Answers the step's id.
	 *
	 * @param (\Closure(Environment): void)|null $change
	 *
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws TurnRunning
	 * @throws DomainException           what `$change` refuses
	 * @throws \InvalidArgumentException
	 */
	public function begin(string $project, string $step, ?\Closure $change = null): string
	{
		$environment = $this->step->environmentOf($project);
		$id = $this->beginOn($environment, $step);
		if (null !== $change) {
			$change($environment);
		}
		$this->step->save($environment);

		return $id;
	}

	/**
	 * Marks the step asked for on an environment its caller holds and saves; the caller then
	 * queues it with queueFor(). Answers the step's id.
	 *
	 * @throws EnvironmentBusy
	 * @throws TurnRunning
	 * @throws \InvalidArgumentException
	 */
	public function beginOn(Environment $environment, string $step): string
	{
		if (!\in_array($step, EnvironmentSteps::ALL, true)) {
			throw new \InvalidArgumentException('Unknown step "'.$step.'".');
		}
		if (\in_array($step, [EnvironmentSteps::CREATE, EnvironmentSteps::SETUP], true) && $this->turns->isRunning($environment->projectKey())) {
			throw TurnRunning::in($environment->projectKey());
		}
		$id = bin2hex(random_bytes(12));
		$environment->begin($step, $id, $this->clock->now());

		return $id;
	}

	public function queueFor(Environment $environment, string $step, string $id): void
	{
		$this->work->queue(new EnvironmentStepWork($environment->projectKey(), $step, $id));
	}
}
