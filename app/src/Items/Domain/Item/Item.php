<?php

declare(strict_types=1);

namespace App\Items\Domain\Item;

use App\Shared\Domain\Identifier\ProjectId;

/**
 * Items, Domain: the aggregate for one piece of work: a defect, a request or a question, from
 * the moment it is written until it ships or is parked.
 *
 * Its state is two things: the phase (where it is in its life, Phase) and the turn (who it waits
 * for, Turn). The Inbox groups by turn; the track on an item shows the phase.
 *
 * Invariants:
 * - it belongs to one project for its whole life;
 * - a new item starts in discussion, waiting for the owner;
 * - phases move only as Phase::canMoveTo allows;
 * - a closed item (shipped or parked) waits for nobody, and an open one always waits for someone;
 * - `waitingSince` is the moment the current turn began, so the Inbox can say how long it waits.
 */
class Item
{
	private function __construct(
		private ItemId $id,
		private ProjectId $projectId,
		private string $title,
		private Source $source,
		private Phase $phase,
		private Turn $turn,
		private \DateTimeImmutable $openedAt,
		private \DateTimeImmutable $waitingSince,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when the title is empty or longer than 200 characters
	 */
	public static function open(ItemId $id, ProjectId $projectId, string $title, Source $source, \DateTimeImmutable $now): self
	{
		$title = trim($title);
		if ('' === $title || mb_strlen($title) > 200) {
			throw new \InvalidArgumentException('An item needs a title of 1 to 200 characters.');
		}

		return new self($id, $projectId, $title, $source, Phase::Discussion, Turn::Owner, $now, $now);
	}

	/**
	 * Moves the item to another phase, waiting for the given party (nobody, when the phase is
	 * closed).
	 *
	 * @throws IllegalMove
	 */
	public function moveTo(Phase $phase, Turn $turn, \DateTimeImmutable $now): void
	{
		if (!$this->phase->canMoveTo($phase)) {
			throw IllegalMove::phase($this->phase, $phase);
		}
		self::assertTurnFits($phase, $turn);
		$this->phase = $phase;
		$this->turn = $turn;
		$this->waitingSince = $now;
	}

	/**
	 * Hands the item to another party without changing its phase: the owner replied, Lenny
	 * stopped to ask, a migration now waits outside.
	 *
	 * @throws IllegalMove
	 */
	public function handTo(Turn $turn, \DateTimeImmutable $now): void
	{
		self::assertTurnFits($this->phase, $turn);
		if ($turn !== $this->turn) {
			$this->turn = $turn;
			$this->waitingSince = $now;
		}
	}

	private static function assertTurnFits(Phase $phase, Turn $turn): void
	{
		if ($phase->isClosed() !== (Turn::Nobody === $turn)) {
			throw IllegalMove::turn($phase, $turn);
		}
	}

	public function id(): ItemId
	{
		return $this->id;
	}

	public function projectId(): ProjectId
	{
		return $this->projectId;
	}

	public function title(): string
	{
		return $this->title;
	}

	public function source(): Source
	{
		return $this->source;
	}

	public function phase(): Phase
	{
		return $this->phase;
	}

	public function turn(): Turn
	{
		return $this->turn;
	}

	public function openedAt(): \DateTimeImmutable
	{
		return $this->openedAt;
	}

	public function waitingSince(): \DateTimeImmutable
	{
		return $this->waitingSince;
	}
}
