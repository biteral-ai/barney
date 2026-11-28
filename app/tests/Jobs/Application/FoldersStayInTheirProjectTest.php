<?php

declare(strict_types=1);

namespace App\Tests\Jobs\Application;

use App\Jobs\Application\Command\ArchiveJobCommand;
use App\Jobs\Application\Command\CreateFolderCommand;
use App\Jobs\Application\Command\FileJobCommand;
use App\Jobs\Application\Command\OpenJobCommand;
use App\Jobs\Application\Command\RemoveFolderCommand;
use App\Jobs\Application\Query\JobListQuery;
use App\Jobs\Application\Query\JobListView;
use App\Jobs\Domain\Folder\FolderId;
use App\Projects\Application\Command\AddProjectCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Protects one project's jobs from another's through folders: a job cannot be filed in another
 * project's folder. And what keeping jobs promises: removing a folder keeps its jobs, out of any
 * folder; an archived job leaves its folder's list for the archive, and comes back to it.
 */
final class FoldersStayInTheirProjectTest extends KernelTestCase
{
	use FreshDatabase;

	private CommandBus $commands;

	private QueryBus $queries;

	private string $litmind;

	private string $job;

	protected function setUp(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$this->commands = $container->get(CommandBus::class);
		$this->queries = $container->get(QueryBus::class);
		$litmind = $this->commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		self::assertInstanceOf(ProjectId::class, $litmind);
		$this->litmind = $litmind->toString();
		$job = $this->commands->dispatch(new OpenJobCommand($this->litmind, 'Scene feed fails for authors without a city', 'sentry'));
		self::assertInstanceOf(\Stringable::class, $job);
		$this->job = (string) $job;
	}

	public function testAJobCannotBeFiledInAnotherProjectsFolder(): void
	{
		$wheeeels = $this->commands->dispatch(new AddProjectCommand('wheeeels', 'Wheeeels'));
		self::assertInstanceOf(ProjectId::class, $wheeeels);
		$theirs = $this->commands->dispatch(new CreateFolderCommand($wheeeels->toString(), 'Exports'));
		self::assertInstanceOf(FolderId::class, $theirs);

		$this->expectException(NotFound::class);
		$this->commands->dispatch(new FileJobCommand($this->litmind, $this->job, $theirs->toString()));
	}

	public function testRemovingAFolderKeepsItsJobs(): void
	{
		$folder = $this->commands->dispatch(new CreateFolderCommand($this->litmind, 'Scenes'));
		self::assertInstanceOf(FolderId::class, $folder);
		$this->commands->dispatch(new FileJobCommand($this->litmind, $this->job, $folder->toString()));
		self::assertSame([$this->job], array_map(static fn ($j): string => $j->id, $this->list()->folders[0]->jobs));

		$this->commands->dispatch(new RemoveFolderCommand($this->litmind, $folder->toString()));

		self::assertSame([], $this->list()->folders);
		self::assertSame([$this->job], array_map(static fn ($j): string => $j->id, $this->list()->loose));
	}

	public function testAnArchivedJobIsInTheArchiveUntilBroughtBack(): void
	{
		$folder = $this->commands->dispatch(new CreateFolderCommand($this->litmind, 'Scenes'));
		self::assertInstanceOf(FolderId::class, $folder);
		$this->commands->dispatch(new FileJobCommand($this->litmind, $this->job, $folder->toString()));

		$this->commands->dispatch(new ArchiveJobCommand($this->litmind, $this->job, true));
		self::assertSame([], $this->list()->folders[0]->jobs);
		self::assertSame([$this->job], array_map(static fn ($j): string => $j->id, $this->list()->archived));

		$this->commands->dispatch(new ArchiveJobCommand($this->litmind, $this->job, false));
		self::assertSame([], $this->list()->archived);
		self::assertSame([$this->job], array_map(static fn ($j): string => $j->id, $this->list()->folders[0]->jobs), 'It comes back to its folder');
	}

	private function list(): JobListView
	{
		return $this->queries->ask(new JobListQuery($this->litmind), JobListView::class);
	}
}
