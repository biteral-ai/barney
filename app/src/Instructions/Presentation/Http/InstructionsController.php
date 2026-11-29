<?php

declare(strict_types=1);

namespace App\Instructions\Presentation\Http;

use App\Instructions\Application\Command\RemoveInstructionCommand;
use App\Instructions\Application\Command\Scopes;
use App\Instructions\Application\Command\WriteInstructionCommand;
use App\Instructions\Application\Query\InstructionsView;
use App\Instructions\Application\Query\InstructionView;
use App\Instructions\Application\Query\ListInstructionsQuery;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Instructions, Presentation: Settings, Instructions. The guides, rules and skills of every
 * project or of one: listed, written, edited and removed.
 */
final readonly class InstructionsController
{
	public const string CSRF_ID = 'settings.instructions';

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
		private Environment $twig,
	) {
	}

	#[Route('/settings/instructions', name: 'settings_instructions', methods: ['GET', 'POST'])]
	public function __invoke(Request $request): Response
	{
		return $this->screen($request, false);
	}

	/**
	 * The form that writes a new instruction, behind the list's + (a section opens on its empty
	 * state). It posts to the section itself, like an edit.
	 */
	#[Route('/settings/new/instructions', name: 'settings_instructions_new', methods: ['GET'])]
	public function add(Request $request): Response
	{
		return $this->screen($request, true);
	}

	/**
	 * The section: the editor of the chosen instruction, the form of a new one while adding or
	 * after a refused write, the empty state otherwise.
	 */
	private function screen(Request $request, bool $adding): Response
	{
		$scope = $request->query->getString('scope', Scopes::GLOBAL);
		$scopes = [Scopes::GLOBAL => null];
		foreach ($this->queries->ask(new ListProjectsQuery(), ProjectsView::class)->projects as $project) {
			$scopes[$project->key] = $project->name;
		}
		if (!\array_key_exists($scope, $scopes)) {
			throw new NotFoundHttpException('No such scope.');
		}

		$problem = null;
		$draft = ['kind' => $request->query->getString('kind', 'guide'), 'name' => $request->query->getString('name'), 'description' => '', 'body' => ''];
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			$kind = $request->request->getString('kind');
			$name = $request->request->getString('name');
			try {
				if ($request->request->has('remove')) {
					$this->commands->dispatch(new RemoveInstructionCommand($scope, $kind, $name));

					return new RedirectResponse($this->urls->generate('settings_instructions', ['scope' => $scope]));
				}
				$description = trim($request->request->getString('description'));
				$this->commands->dispatch(new WriteInstructionCommand($scope, $kind, $name, $request->request->getString('body'), '' === $description ? null : $description));

				return new RedirectResponse($this->urls->generate('settings_instructions', ['scope' => $scope, 'kind' => $kind, 'name' => $name]));
			} catch (DomainException|\InvalidArgumentException $refused) {
				$problem = $refused->getMessage();
				$draft = ['kind' => $kind, 'name' => $name, 'description' => $request->request->getString('description'), 'body' => $request->request->getString('body')];
			}
		}

		$files = $this->queries->ask(new ListInstructionsQuery($scope), InstructionsView::class)->files;
		$editing = null;
		foreach ($files as $file) {
			if ($file->kind === $draft['kind'] && $file->name === $draft['name']) {
				$editing = $file;
			}
		}
		if ($editing instanceof InstructionView && null === $problem) {
			$draft = ['kind' => $editing->kind, 'name' => $editing->name, 'description' => (string) $editing->description, 'body' => $editing->body];
		}

		return new Response($this->twig->render('settings/instructions.html.twig', [
			'scope' => $scope,
			'scopes' => $scopes,
			'files' => $files,
			'editing' => $editing,
			'adding' => $adding,
			'draft' => $draft,
			'problem' => $problem,
		]));
	}
}
