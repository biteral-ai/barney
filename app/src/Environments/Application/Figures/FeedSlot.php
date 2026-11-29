<?php

declare(strict_types=1);

namespace App\Environments\Application\Figures;

use App\Environments\Application\Port\ContainerFeed;
use App\Environments\Application\Port\ContainerReading;

/**
 * Environments, Application: one feed the sampler keeps open, opened again after it ends.
 *
 * A feed that ended, could not be opened, or has said nothing for SILENT_AFTER seconds (a
 * connection that hangs) is closed and opened again after a wait: FIRST_WAIT seconds, doubled each
 * time it fails again, LONGEST_WAIT at most, back to the first once a reading arrives. So a
 * stopped container is not asked every second, and one that comes back is seen within a minute.
 *
 * @internal used by FiguresSampler only
 */
final class FeedSlot
{
	public const int FIRST_WAIT = 5;
	public const int LONGEST_WAIT = 60;
	public const int SILENT_AFTER = 30;

	private ?ContainerFeed $feed = null;
	private int $openAt = 0;
	private int $wait = self::FIRST_WAIT;
	private int $heardAt = 0;

	/** Why the feed is not giving readings, while it is not. */
	public ?string $failure = null;

	/**
	 * @param \Closure(): ContainerFeed $open
	 */
	public function __construct(private readonly \Closure $open)
	{
	}

	/**
	 * The newest readings since the last call, or null when none arrived.
	 *
	 * @return list<ContainerReading>|null
	 */
	public function pump(int $now): ?array
	{
		if (null === $this->feed) {
			if ($now < $this->openAt) {
				return null;
			}
			try {
				$this->feed = ($this->open)();
				$this->heardAt = $now;
			} catch (\Exception $refused) {
				$this->retryLater($now, $refused->getMessage());

				return null;
			}
		}
		$readings = $this->feed->readings();
		if (null !== $readings) {
			$this->heardAt = $now;
			$this->wait = self::FIRST_WAIT;
			$this->failure = null;
		}
		if (!$this->feed->isOpen()) {
			$this->retryLater($now, $this->feed->failure());
		} elseif ($now - $this->heardAt >= self::SILENT_AFTER) {
			$this->retryLater($now, 'No figures for '.self::SILENT_AFTER.' seconds.');
		}

		return $readings;
	}

	public function close(): void
	{
		$this->feed?->close();
		$this->feed = null;
	}

	private function retryLater(int $now, string $why): void
	{
		$this->close();
		$this->failure = '' === trim($why) ? 'The figures stopped.' : $why;
		$this->openAt = $now + $this->wait;
		$this->wait = min($this->wait * 2, self::LONGEST_WAIT);
	}
}
