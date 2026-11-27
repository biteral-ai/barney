<?php

declare(strict_types=1);

namespace App\Runs\Infrastructure\Persistence;

use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Runs, Infrastructure: turns in the database (table `runs_turn`).
 */
final readonly class DoctrineTurnRepository implements TurnRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function add(Turn $turn): void
	{
		$this->entities->persist($turn);
		$this->entities->flush();
	}

	public function save(Turn $turn): void
	{
		$this->entities->flush();
	}

	public function find(TurnId $id): ?Turn
	{
		return $this->entities->find(Turn::class, $id);
	}

	public function ofItem(string $itemId): array
	{
		return array_values($this->entities->getRepository(Turn::class)->findBy(['itemId' => $itemId], ['queuedAt' => 'ASC']));
	}
}
