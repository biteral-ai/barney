<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Runs\Application\Event\TitleSuggested;
use App\Runs\Application\Event\TurnEnded;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnPurpose;
use App\Runs\Domain\Turn\TurnRepository;
use App\Runs\Domain\Turn\TurnStatus;
use App\Shared\Application\Bus\EventBus;
use App\Shared\Domain\Time\Clock;

/**
 * Runs, Application: tells whoever waits for a turn how it ended, whoever ended it: the work that
 * followed it, the sweep of stale turns, or a failure of Barney's own. An answering turn gives
 * TurnEnded (its conversation gets the reply or the failure, and the job goes back to the owner);
 * a naming turn gives TitleSuggested. The turn is marked announced only once its event went out,
 * so a worker that dies in between announces again when its work is given again; those who listen
 * take the same turn twice without doing anything twice.
 */
final readonly class TurnAnnouncer
{
	public function __construct(
		private TurnRepository $turns,
		private EventBus $events,
		private Clock $clock,
	) {
	}

	/**
	 * Announces a turn that ended and was not announced yet; does nothing otherwise.
	 */
	public function announce(Turn $turn): void
	{
		if (!$turn->awaitsAnnouncing()) {
			return;
		}
		$failed = TurnStatus::Failed === $turn->status();
		match ($turn->purpose()) {
			TurnPurpose::Answer => $this->events->publish(new TurnEnded(
				$turn->id()->toString(),
				$turn->projectId()->toString(),
				$turn->job(),
				$failed,
				$failed ? (string) $turn->failure() : (string) $turn->reply(),
				$turn->totalTokens(),
			)),
			TurnPurpose::Title => $this->events->publish(new TitleSuggested(
				$turn->projectId()->toString(),
				$turn->job(),
				$failed ? null : self::title((string) $turn->reply()),
				$turn->message(),
			)),
			TurnPurpose::Check => null,
		};
		$turn->announced($this->clock->now());
		$this->turns->save($turn);
	}

	private static function title(string $reply): ?string
	{
		$title = NameJobWorkHandler::clean($reply);

		return '' === $title ? null : $title;
	}
}
