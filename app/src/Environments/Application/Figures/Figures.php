<?php

declare(strict_types=1);

namespace App\Environments\Application\Figures;

use App\Environments\Application\Port\HostCapacity;

/**
 * Environments, Application: what every project's containers use, as the sampler last saw it.
 */
final readonly class Figures
{
	/**
	 * @param array<string, HostCapacity>   $hosts    by host id; a host that never answered is missing
	 * @param array<string, ProjectFigures> $projects by project key
	 */
	public function __construct(
		public \DateTimeImmutable $takenAt,
		public array $hosts,
		public array $projects,
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		return [
			'takenAt' => $this->takenAt->format(\DATE_ATOM),
			'hosts' => array_map(static fn (HostCapacity $host): array => ['memory' => $host->memoryBytes, 'processors' => $host->processors], $this->hosts),
			'projects' => array_map(static fn (ProjectFigures $project): array => $project->toArray(), $this->projects),
		];
	}

	/**
	 * @param array<mixed> $data
	 *
	 * @throws \InvalidArgumentException when the data is not a copy of Figures
	 */
	public static function fromArray(array $data): self
	{
		$takenAt = \DateTimeImmutable::createFromFormat(\DATE_ATOM, SavedValues::string($data, 'takenAt'));
		if (false === $takenAt) {
			throw new \InvalidArgumentException('The saved figures have no valid time.');
		}
		$hosts = [];
		foreach (SavedValues::array($data, 'hosts') as $id => $host) {
			$host = is_array($host) ? $host : [];
			$hosts[(string) $id] = new HostCapacity(SavedValues::int($host, 'memory'), SavedValues::int($host, 'processors'));
		}
		$projects = [];
		foreach (SavedValues::array($data, 'projects') as $key => $project) {
			$projects[(string) $key] = ProjectFigures::fromArray(is_array($project) ? $project : []);
		}

		return new self($takenAt->setTimezone(new \DateTimeZone('UTC')), $hosts, $projects);
	}
}
