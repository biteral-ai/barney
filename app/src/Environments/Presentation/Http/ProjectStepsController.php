<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Http;

use App\Environments\Application\Command\AddPackagesCommand;
use App\Environments\Application\Command\StartEnvironmentStepCommand;
use App\Environments\Application\Command\StopEnvironmentStepCommand;
use App\Environments\Application\Command\TrustHostKeyCommand;
use App\Shared\Application\Bus\Command;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Environments, Presentation: what runs on a project's work host, asked from its page: a step
 * (build, clone or fetch, setup, start, stop), stopping the one that runs, trusting the key read
 * from a repository's server of the owner's own (the clone follows), and adding packages to the
 * image (a rebuild follows). Every one runs in the worker; the page follows it and shows where it
 * got to. A refusal (another step runs, an agent's turn runs there) is said on the page.
 */
final readonly class ProjectStepsController
{
	public function __construct(
		private CommandBus $commands,
		private FormGuard $guard,
		private ProjectPage $page,
	) {
	}

	#[Route('/settings/projects/{key}/steps/{step}', name: 'settings_project_step', requirements: ['step' => 'create|clone|setup|start|stop'], methods: ['POST'])]
	public function start(Request $request, string $key, string $step): Response
	{
		return $this->run($request, $key, new StartEnvironmentStepCommand($key, $step));
	}

	/**
	 * Stops the step that runs (or cancels the one that waits for a worker).
	 */
	#[Route('/settings/projects/{key}/halt', name: 'settings_project_halt', methods: ['POST'])]
	public function halt(Request $request, string $key): Response
	{
		return $this->run($request, $key, new StopEnvironmentStepCommand($key));
	}

	/**
	 * Trusts the server's key whose fingerprint the owner compared; the clone starts.
	 */
	#[Route('/settings/projects/{key}/trust', name: 'settings_project_trust', methods: ['POST'])]
	public function trust(Request $request, string $key): Response
	{
		return $this->run($request, $key, new TrustHostKeyCommand($key, $request->request->getString('fingerprint')));
	}

	/**
	 * Adds Debian packages to the image and rebuilds: those posted (`packages[]`, what a problem
	 * found says would cure it).
	 */
	#[Route('/settings/projects/{key}/packages', name: 'settings_project_packages', methods: ['POST'])]
	public function packages(Request $request, string $key): Response
	{
		$packages = array_values(array_filter($request->request->all('packages'), \is_string(...)));

		return $this->run($request, $key, new AddPackagesCommand($key, $packages));
	}

	private function run(Request $request, string $key, Command $command): Response
	{
		$this->guard->check($request, ProjectPage::CSRF_ID);
		$project = $this->page->project($key);
		try {
			$this->commands->dispatch($command);
		} catch (DomainException|\InvalidArgumentException $refused) {
			return $this->page->show($request, $project, $refused->getMessage());
		}

		return $this->page->back($key);
	}
}
