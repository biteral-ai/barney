<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Docker;

use App\Environments\Application\Port\ContainerReading;

/**
 * Environments, Infrastructure: reads what `docker stats --format '{{json .}}'` keeps writing.
 *
 * Docker draws it as a screen even when nothing is a terminal: every frame is a JSON line per
 * container, each followed by "clear to the end of the line" (ESC [K), and the frame ends with
 * "clear to the end of the screen" (ESC [J), before the cursor goes home (ESC [H) for the next.
 * So a frame is complete once its ESC [J arrived; what follows is kept for the next call.
 * A frame with no containers is a complete, empty reading.
 */
final class DockerStatsFrames
{
	private const string FRAME_END = "\e[J";
	private const int MOST_BUFFERED = 1_048_576;

	private string $buffer = '';

	/**
	 * Takes what arrived and answers the newest complete frame in it, or null when none ended.
	 *
	 * @return list<ContainerReading>|null
	 */
	public function add(string $chunk): ?array
	{
		$this->buffer .= $chunk;
		$end = strrpos($this->buffer, self::FRAME_END);
		if (false === $end) {
			// A frame is a few hundred bytes a container: this much without an end is not stats.
			$this->buffer = substr($this->buffer, -self::MOST_BUFFERED);

			return null;
		}
		$frames = substr($this->buffer, 0, $end);
		$this->buffer = substr($this->buffer, $end + strlen(self::FRAME_END));
		$previous = strrpos($frames, self::FRAME_END);
		$frame = false === $previous ? $frames : substr($frames, $previous + strlen(self::FRAME_END));

		$readings = [];
		foreach (explode("\n", (string) preg_replace('/\e\[[0-9;]*[A-Za-z]/', '', $frame)) as $line) {
			$reading = self::reading(trim($line));
			if (null !== $reading) {
				$readings[] = $reading;
			}
		}

		return $readings;
	}

	/**
	 * Bytes in what Docker prints ("82MiB", "23.08GiB", "1.5kB", "0B"): powers of 1024 with an
	 * "i", of 1000 without.
	 */
	public static function bytes(string $text): int
	{
		if (1 !== preg_match('/^(\d+(?:\.\d+)?)\s*([kKMGTP]?)(i?)B$/D', trim($text), $match)) {
			return 0;
		}
		$power = ['' => 0, 'K' => 1, 'M' => 2, 'G' => 3, 'T' => 4, 'P' => 5][strtoupper($match[2])];

		return (int) round((float) $match[1] * (('i' === $match[3] ? 1024 : 1000) ** $power));
	}

	private static function reading(string $line): ?ContainerReading
	{
		if (!str_starts_with($line, '{')) {
			return null;
		}
		try {
			$row = json_decode($line, true, 4, \JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return null;
		}
		if (!is_array($row) || !is_string($row['Name'] ?? null) || '' === $row['Name']) {
			return null;
		}
		$text = static fn (string $key): string => is_string($row[$key] ?? null) ? $row[$key] : '';
		[$used, $limit] = array_pad(explode('/', $text('MemUsage')), 2, '');

		return new ContainerReading(
			$row['Name'],
			(float) rtrim($text('CPUPerc'), '%'),
			self::bytes($used),
			self::bytes($limit),
			(int) $text('PIDs'),
		);
	}
}
