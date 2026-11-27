<?php

declare(strict_types=1);

namespace App\Tests\Items\Domain;

use App\Items\Domain\Item\IllegalMove;
use App\Items\Domain\Item\Item;
use App\Items\Domain\Item\ItemId;
use App\Items\Domain\Item\Phase;
use App\Items\Domain\Item\Source;
use App\Items\Domain\Item\Turn;
use App\Shared\Domain\Identifier\ProjectId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Protects the business rules of an item's life: nothing gets built that was not proposed and
 * approved, nothing ships that was not reviewed, and an item never sits unowned in the Inbox.
 */
final class ItemLifeTest extends TestCase
{
	private \DateTimeImmutable $now;

	protected function setUp(): void
	{
		$this->now = new \DateTimeImmutable('2026-11-27 10:00:00', new \DateTimeZone('UTC'));
	}

	private function newItem(): Item
	{
		return Item::open(ItemId::generate(), ProjectId::generate(), 'Share card renders blank', Source::Backlog, $this->now);
	}

	public function testANewItemWaitsForTheOwnerInDiscussion(): void
	{
		$item = $this->newItem();

		self::assertSame(Phase::Discussion, $item->phase());
		self::assertSame(Turn::Owner, $item->turn());
		self::assertEquals($this->now, $item->waitingSince());
	}

	/**
	 * @return iterable<string, array{Phase, Phase}>
	 */
	public static function forbiddenMoves(): iterable
	{
		yield 'building what was never proposed' => [Phase::Discussion, Phase::Building];
		yield 'committing what was never reviewed' => [Phase::Building, Phase::ReadyToCommit];
		yield 'shipping what was never reviewed' => [Phase::Building, Phase::Shipped];
		yield 'shipping without the commit approval' => [Phase::Review, Phase::Shipped];
		yield 'reopening a shipped item' => [Phase::Shipped, Phase::Discussion];
		yield 'parking a shipped item' => [Phase::Shipped, Phase::Parked];
		yield 'building a parked item without discussing it again' => [Phase::Parked, Phase::Building];
	}

	#[DataProvider('forbiddenMoves')]
	public function testAForbiddenMoveIsRefused(Phase $from, Phase $to): void
	{
		self::assertFalse($from->canMoveTo($to));
	}

	public function testTheWholeLifeRunsFromDiscussionToShipped(): void
	{
		$item = $this->newItem();
		foreach ([Phase::Proposal, Phase::Building, Phase::Review, Phase::ReadyToCommit] as $phase) {
			$item->moveTo($phase, Turn::Lenny, $this->now);
		}
		$item->moveTo(Phase::Shipped, Turn::Nobody, $this->now);

		self::assertSame(Phase::Shipped, $item->phase());
	}

	public function testAnItemCannotSkipItsReview(): void
	{
		$item = $this->newItem();
		$item->moveTo(Phase::Proposal, Turn::Owner, $this->now);
		$item->moveTo(Phase::Building, Turn::Lenny, $this->now);

		$this->expectException(IllegalMove::class);
		$item->moveTo(Phase::ReadyToCommit, Turn::Owner, $this->now);
	}

	public function testAnOpenItemAlwaysWaitsForSomeone(): void
	{
		$item = $this->newItem();

		$this->expectException(IllegalMove::class);
		$item->handTo(Turn::Nobody, $this->now);
	}

	public function testAClosedItemWaitsForNobody(): void
	{
		$item = $this->newItem();

		$this->expectException(IllegalMove::class);
		$item->moveTo(Phase::Parked, Turn::Owner, $this->now);
	}

	public function testHandingOverRestartsTheWaitButHandingToTheSamePartyDoesNot(): void
	{
		$item = $this->newItem();
		$later = $this->now->modify('+2 hours');
		$item->handTo(Turn::Owner, $later);
		self::assertEquals($this->now, $item->waitingSince());

		$item->handTo(Turn::Lenny, $later);
		self::assertEquals($later, $item->waitingSince());
	}
}
