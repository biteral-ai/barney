<?php

declare(strict_types=1);

namespace App\Environments\Application\Figures;

use App\Environments\Application\Port\ContainerReading;

/**
 * Environments, Application: what one project's container uses.
 *
 * - `total`: the project's container as the host sees it, everything inside it included (its
 *   dev services, the agent's turns, its own Docker); null until the host has answered;
 * - `containers`: the dev services running inside it, each on its own;
 * - `failure`: why some of its figures cannot be read, while they cannot;
 * - `history`: the total over the last hour, a point every ten seconds: [unix time, CPU, memory];
 * - `recent`: each container's last readings, by its name, oldest first, one per save of the
 *   sampler (FiguresSampler::RECENT_POINTS at most): [CPU, memory], both in percent, the memory
 *   of its own limit, or of FiguresSampler::MEMORY_SCALE when it has none.
 */
final readonly class ProjectFigures
{
	/**
	 * @param list<ContainerReading>                   $containers
	 * @param list<array{int, float, int}>             $history
	 * @param array<string, list<array{float, float}>> $recent
	 */
	public function __construct(
		public string $projectKey,
		public string $hostId,
		public string $containerName,
		public ?ContainerReading $total,
		public array $containers,
		public ?string $failure,
		public array $history,
		public array $recent = [],
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		return [
			'projectKey' => $this->projectKey,
			'hostId' => $this->hostId,
			'containerName' => $this->containerName,
			'total' => null === $this->total ? null : self::reading($this->total),
			'containers' => array_map(self::reading(...), $this->containers),
			'failure' => $this->failure,
			'history' => $this->history,
			'recent' => $this->recent,
		];
	}

	/**
	 * @param array<mixed> $data
	 *
	 * @throws \InvalidArgumentException when the data is not a copy of ProjectFigures
	 */
	public static function fromArray(array $data): self
	{
		$total = $data['total'] ?? null;
		$failure = $data['failure'] ?? null;
		$history = [];
		foreach (SavedValues::array($data, 'history') as $point) {
			if (!is_array($point) || !array_is_list($point) || 3 !== count($point)) {
				throw new \InvalidArgumentException('The saved figures have a point of history that is not one.');
			}
			$history[] = [SavedValues::int($point, 0), SavedValues::float($point, 1), SavedValues::int($point, 2)];
		}
		$recent = [];
		foreach (is_array($data['recent'] ?? null) ? $data['recent'] : [] as $name => $readings) {
			if (!is_string($name) || !is_array($readings) || !array_is_list($readings)) {
				throw new \InvalidArgumentException('The saved figures have recent readings that are not a container\'s.');
			}
			$recent[$name] = array_map(static function (mixed $reading): array {
				if (!is_array($reading) || !array_is_list($reading) || 2 !== count($reading)) {
					throw new \InvalidArgumentException('The saved figures have a recent reading that is not one.');
				}

				return [SavedValues::float($reading, 0), SavedValues::float($reading, 1)];
			}, $readings);
		}

		return new self(
			SavedValues::string($data, 'projectKey'),
			SavedValues::string($data, 'hostId'),
			SavedValues::string($data, 'containerName'),
			is_array($total) ? self::unreading($total) : null,
			array_map(static fn (mixed $container): ContainerReading => self::unreading(is_array($container) ? $container : []), array_values(SavedValues::array($data, 'containers'))),
			is_string($failure) ? $failure : null,
			$history,
			$recent,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function reading(ContainerReading $reading): array
	{
		return ['name' => $reading->name, 'cpu' => $reading->cpuPercent, 'memory' => $reading->memoryBytes, 'limit' => $reading->memoryLimitBytes, 'processes' => $reading->processes];
	}

	/**
	 * @param array<mixed> $data
	 */
	private static function unreading(array $data): ContainerReading
	{
		return new ContainerReading(SavedValues::string($data, 'name'), SavedValues::float($data, 'cpu'), SavedValues::int($data, 'memory'), SavedValues::int($data, 'limit'), SavedValues::int($data, 'processes'));
	}
}
