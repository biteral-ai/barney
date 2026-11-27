<?php

declare(strict_types=1);

namespace App\Items\Domain\Item;

/**
 * Items, Domain: where an item is in its life, the steps of the track at the top of an item.
 *
 * Moves (canMoveTo) only forward, with three ways back that the workflow needs: a proposal sent
 * back to discussion, a review that rejects the build, and a parked item brought back by the
 * owner's answer. Shipped is final. Parked is reachable from every open phase, because any item
 * can stop for good.
 */
enum Phase: string
{
	/** The owner and Lenny talk it through; drafts and studies happen here. */
	case Discussion = 'discussion';
	/** Lenny wrote how it would solve it; the owner approves it or asks for changes. */
	case Proposal = 'proposal';
	/** The builder works on the approved proposal. */
	case Building = 'building';
	/** The verifier and the reviewers check the build. */
	case Review = 'review';
	/** Everything passed; the commit waits for the owner's approval. */
	case ReadyToCommit = 'ready-to-commit';
	/** Committed and deployed. Final. */
	case Shipped = 'shipped';
	/** Stopped for good after failed attempts or by the owner; only the owner brings it back. */
	case Parked = 'parked';

	/**
	 * The phases of the track, in order. Parked is off the track.
	 *
	 * @return list<self>
	 */
	public static function track(): array
	{
		return [self::Discussion, self::Proposal, self::Building, self::Review, self::ReadyToCommit, self::Shipped];
	}

	public function isClosed(): bool
	{
		return self::Shipped === $this || self::Parked === $this;
	}

	public function canMoveTo(self $next): bool
	{
		if (self::Parked === $next) {
			return !$this->isClosed();
		}

		return match ($this) {
			self::Discussion => self::Proposal === $next,
			self::Proposal => self::Building === $next || self::Discussion === $next,
			self::Building => self::Review === $next,
			self::Review => self::ReadyToCommit === $next || self::Building === $next,
			self::ReadyToCommit => self::Shipped === $next,
			self::Shipped => false,
			self::Parked => self::Discussion === $next,
		};
	}
}
