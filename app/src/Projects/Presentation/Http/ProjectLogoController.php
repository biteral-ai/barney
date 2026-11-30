<?php

declare(strict_types=1);

namespace App\Projects\Presentation\Http;

use App\Projects\Application\Command\RemoveProjectLogoCommand;
use App\Projects\Application\Command\SetProjectLogoCommand;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Presentation\Http\FormGuard;
use App\Shared\Presentation\Http\UploadedPicture;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Projects, Presentation: a project's logo, uploaded or removed from its settings page
 * (Projects:LogoField). Back to that page, with why when the picture was refused.
 */
final readonly class ProjectLogoController
{
	public const string CSRF_ID = 'projects.logo';

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
	) {
	}

	#[Route('/settings/projects/{key}/logo', name: 'projects_logo', methods: ['POST'])]
	public function __invoke(Request $request, string $key): RedirectResponse
	{
		$this->guard->check($request, self::CSRF_ID);
		try {
			$project = $this->queries->ask(new FindProjectByKeyQuery($key), ProjectView::class);
		} catch (NotFound|\InvalidArgumentException) {
			throw new NotFoundHttpException('No such project.');
		}
		try {
			if ('remove' === $request->request->getString('action')) {
				$this->commands->dispatch(new RemoveProjectLogoCommand($project->id));
			} else {
				$this->commands->dispatch(new SetProjectLogoCommand($project->id, UploadedPicture::from($request)));
			}
		} catch (DomainException|\InvalidArgumentException $refused) {
			$session = $request->getSession();
			if ($session instanceof FlashBagAwareSessionInterface) {
				$session->getFlashBag()->add('logo', $refused->getMessage());
			}
		}

		return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]));
	}
}
