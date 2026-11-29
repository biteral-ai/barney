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
 * - `history`: the total over the last hour, a point every ten seconds: [unix time, CPU, memory].
 */
final readonly class ProjectFigures
{
	/**
	 * @param list<ContainerReading>       $containers
	 * @param list<array{int, float, int}> $history
	 */
	public function __construct(
		public string $projectKey,
		public string $hostId,
		public string $containerName,
		public ?ContainerReading $total,
		public array $containers,
		public ?string $failure,
		public array $history,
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

		return new self(
			SavedValues::string($data, 'projectKey'),
			SavedValues::string($data, 'hostId'),
			SavedValues::string($data, 'containerName'),
			is_array($total) ? self::unreading($total) : null,
			array_map(static fn (mixed $container): ContainerReading => self::unreading(is_array($container) ? $container : []), array_values(SavedValues::array($data, 'containers'))),
			is_string($failure) ? $failure : null,
			$history,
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
