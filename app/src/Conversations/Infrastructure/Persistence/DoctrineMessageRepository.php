<?php

declare(strict_types=1);

namespace App\Conversations\Infrastructure\Persistence;

use App\Conversations\Domain\Message\Message;
use App\Conversations\Domain\Message\MessageRepository;
use App\Shared\Domain\Identifier\ProjectId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Conversations, Infrastructure: messages in the database (table `conversations_message`).
 */
final readonly class DoctrineMessageRepository implements MessageRepository
{
	public function __construct(private EntityManagerInterface $entities)
	{
	}

	public function add(Message $message): void
	{
		$this->entities->persist($message);
		$this->entities->flush();
	}

	public function hasOfTurn(ProjectId $projectId, string $turnId): bool
	{
		return null !== $this->entities->getRepository(Message::class)->findOneBy(['projectId' => $projectId, 'turnId' => $turnId]);
	}

	public function ofJob(ProjectId $projectId, string $jobId): array
	{
		return array_values($this->entities->getRepository(Message::class)->findBy(['projectId' => $projectId, 'jobId' => $jobId], ['createdAt' => 'ASC']));
	}

	public function removeOfProject(ProjectId $projectId): void
	{
		$this->entities->createQueryBuilder()
			->delete(Message::class, 'message')
			->where('message.projectId = :project')
			->setParameter('project', $projectId, 'project_id')
			->getQuery()
			->execute();
	}

	public function removeOfJob(ProjectId $projectId, string $jobId): void
	{
		$this->entities->createQueryBuilder()
			->delete(Message::class, 'message')
			->where('message.projectId = :project')
			->andWhere('message.jobId = :job')
			->setParameter('project', $projectId, 'project_id')
			->setParameter('job', $jobId)
			->getQuery()
			->execute();
	}
}
