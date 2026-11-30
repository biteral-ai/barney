<?php

declare(strict_types=1);

namespace App\Jobs\Presentation\Http;

use App\Jobs\Application\Command\ArchiveJobCommand;
use App\Jobs\Application\Command\CreateFolderCommand;
use App\Jobs\Application\Command\FileJobCommand;
use App\Jobs\Application\Command\RemoveFolderCommand;
use App\Jobs\Application\Command\RenameFolderCommand;
use App\Jobs\Application\Command\RenameJobCommand;
use App\Projects\Application\Port\CurrentProject;
use App\Projects\Application\Query\ProjectView;
use App\Shared\Application\Bus\Command;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Jobs, Presentation: how the person keeps the current project's jobs: renaming one, filing it in
 * a folder, archiving it or bringing it back; creating, renaming and removing folders. Each goes
 * back to the page it came from (the form's `back`, a path of Barney's own), or to the job.
 * Deleting a job is Conversations' (DiscardJobController), since its conversation goes with it.
 */
final readonly class ManageJobsController
{
	public function __construct(
		private CommandBus $commands,
		private CurrentProject $currentProject,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
	) {
	}

	#[Route('/jobs/{id}/title', name: 'jobs_rename', methods: ['POST'])]
	public function rename(Request $request, string $id): RedirectResponse
	{
		return $this->run($request, static fn (ProjectView $project): Command => new RenameJobCommand($project->id, $id, $request->request->getString('name')), $id);
	}

	#[Route('/jobs/{id}/folder', name: 'jobs_file', methods: ['POST'])]
	public function file(Request $request, string $id): RedirectResponse
	{
		$folder = $request->request->getString('folder');

		return $this->run($request, static fn (ProjectView $project): Command => new FileJobCommand($project->id, $id, '' === $folder ? null : $folder), $id);
	}

	#[Route('/jobs/{id}/archive', name: 'jobs_archive', methods: ['POST'])]
	public function archive(Request $request, string $id): RedirectResponse
	{
		$archived = '0' !== $request->request->getString('archived', '1');

		return $this->run($request, static fn (ProjectView $project): Command => new ArchiveJobCommand($project->id, $id, $archived), $id);
	}

	#[Route('/folders', name: 'folders_create', methods: ['POST'])]
	public function createFolder(Request $request): RedirectResponse
	{
		return $this->run($request, static fn (ProjectView $project): Command => new CreateFolderCommand($project->id, $request->request->getString('name')), null);
	}

	#[Route('/folders/{id}/name', name: 'folders_rename', methods: ['POST'])]
	public function renameFolder(Request $request, string $id): RedirectResponse
	{
		return $this->run($request, static fn (ProjectView $project): Command => new RenameFolderCommand($project->id, $id, $request->request->getString('name')), null);
	}

	#[Route('/folders/{id}/delete', name: 'folders_remove', methods: ['POST'])]
	public function removeFolder(Request $request, string $id): RedirectResponse
	{
		return $this->run($request, static fn (ProjectView $project): Command => new RemoveFolderCommand($project->id, $id), null);
	}

	/**
	 * @param \Closure(ProjectView): Command $command
	 */
	private function run(Request $request, \Closure $command, ?string $jobId): RedirectResponse
	{
		$this->guard->check($request, JobsController::CSRF_ID);
		$project = $this->currentProject->get() ?? throw new NotFoundHttpException('No project.');
		try {
			$this->commands->dispatch($command($project));
		} catch (NotFound) {
			throw new NotFoundHttpException('Not in this project.');
		} catch (\InvalidArgumentException $refused) {
			$session = $request->getSession();
			if ($session instanceof FlashBagAwareSessionInterface) {
				$session->getFlashBag()->add('jobs', $refused->getMessage());
			}
		}

		return new RedirectResponse(self::back($request) ?? (null === $jobId ? $this->urls->generate('jobs_new') : $this->urls->generate('jobs_show', ['id' => $jobId])));
	}

	/**
	 * The page the form came from, only when it is a path of Barney's own (never another site).
	 */
	public static function back(Request $request): ?string
	{
		$back = $request->request->getString('back');

		return 1 === preg_match('#^/(?!/)[^\s\\\\]*$#D', $back) ? $back : null;
	}
}
