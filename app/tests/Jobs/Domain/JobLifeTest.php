<?php

declare(strict_types=1);

namespace App\Tests\Jobs\Domain;

use App\Jobs\Domain\Job\IllegalMove;
use App\Jobs\Domain\Job\Job;
use App\Jobs\Domain\Job\JobId;
use App\Jobs\Domain\Job\Phase;
use App\Jobs\Domain\Job\Source;
use App\Jobs\Domain\Job\Turn;
use App\Shared\Domain\Identifier\ProjectId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Protects the business rules of a job's life: nothing gets built that was not proposed and
 * approved, nothing ships that was not reviewed, and a job never sits unowned. And how the person
 * keeps it: a title they gave is never replaced by a suggested one.
 */
final class JobLifeTest extends TestCase
{
	private \DateTimeImmutable $now;

	protected function setUp(): void
	{
		$this->now = new \DateTimeImmutable('2026-11-27 10:00:00', new \DateTimeZone('UTC'));
	}

	private function newJob(): Job
	{
		return Job::open(JobId::generate(), ProjectId::generate(), 'Share card renders blank', Source::Backlog, $this->now);
	}

	public function testANewJobWaitsForTheOwnerInDiscussion(): void
	{
		$job = $this->newJob();

		self::assertSame(Phase::Discussion, $job->phase());
		self::assertSame(Turn::Owner, $job->turn());
		self::assertEquals($this->now, $job->waitingSince());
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
		yield 'reopening a shipped job' => [Phase::Shipped, Phase::Discussion];
		yield 'parking a shipped job' => [Phase::Shipped, Phase::Parked];
		yield 'building a parked job without discussing it again' => [Phase::Parked, Phase::Building];
	}

	#[DataProvider('forbiddenMoves')]
	public function testAForbiddenMoveIsRefused(Phase $from, Phase $to): void
	{
		self::assertFalse($from->canMoveTo($to));
	}

	public function testTheWholeLifeRunsFromDiscussionToShipped(): void
	{
		$job = $this->newJob();
		foreach ([Phase::Proposal, Phase::Building, Phase::Review, Phase::ReadyToCommit] as $phase) {
			$job->moveTo($phase, Turn::Barney, $this->now);
		}
		$job->moveTo(Phase::Shipped, Turn::Nobody, $this->now);

		self::assertSame(Phase::Shipped, $job->phase());
	}

	public function testAJobCannotSkipItsReview(): void
	{
		$job = $this->newJob();
		$job->moveTo(Phase::Proposal, Turn::Owner, $this->now);
		$job->moveTo(Phase::Building, Turn::Barney, $this->now);

		$this->expectException(IllegalMove::class);
		$job->moveTo(Phase::ReadyToCommit, Turn::Owner, $this->now);
	}

	public function testAnOpenJobAlwaysWaitsForSomeone(): void
	{
		$job = $this->newJob();

		$this->expectException(IllegalMove::class);
		$job->handTo(Turn::Nobody, $this->now);
	}

	public function testAClosedJobWaitsForNobody(): void
	{
		$job = $this->newJob();

		$this->expectException(IllegalMove::class);
		$job->moveTo(Phase::Parked, Turn::Owner, $this->now);
	}

	public function testHandingOverRestartsTheWaitButHandingToTheSamePartyDoesNot(): void
	{
		$job = $this->newJob();
		$later = $this->now->modify('+2 hours');
		$job->handTo(Turn::Owner, $later);
		self::assertEquals($this->now, $job->waitingSince());

		$job->handTo(Turn::Barney, $later);
		self::assertEquals($later, $job->waitingSince());
	}

	public function testASuggestedTitleNamesAJobUntilThePersonNamesIt(): void
	{
		$job = Job::start(JobId::generate(), ProjectId::generate(), $this->now);
		self::assertNull($job->title(), 'A job started by writing waits for its title');

		self::assertTrue($job->suggestTitle('Share card renders blank'));
		self::assertSame('Share card renders blank', $job->title());

		$job->rename('Blank share cards');
		self::assertFalse($job->suggestTitle('Something else'));
		self::assertSame('Blank share cards', $job->title());
	}
}
