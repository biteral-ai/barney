<?php

declare(strict_types=1);

namespace App\Projects\Presentation\Http;

use App\Projects\Application\Command\RemoveProjectLogoCommand;
use App\Projects\Application\Command\SetProjectLogoCommand;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Application\Port\Images;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Component\HttpFoundation\File\UploadedFile;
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
				$this->commands->dispatch(new SetProjectLogoCommand($project->id, self::picture($request)));
			}
		} catch (DomainException|\InvalidArgumentException $refused) {
			$session = $request->getSession();
			if ($session instanceof FlashBagAwareSessionInterface) {
				$session->getFlashBag()->add('logo', $refused->getMessage());
			}
		}

		return new RedirectResponse($this->urls->generate('settings_project', ['key' => $key]));
	}

	/**
	 * The uploaded picture's bytes.
	 *
	 * @throws \InvalidArgumentException when none arrived, or it is over the limit
	 */
	public static function picture(Request $request): string
	{
		$file = $request->files->get('picture');
		if (!$file instanceof UploadedFile || !$file->isValid()) {
			throw new \InvalidArgumentException('Choose a picture to upload (PNG, JPEG or WebP, 5 MB at most).');
		}
		if ($file->getSize() > Images::MAX_BYTES) {
			throw new \InvalidArgumentException('The picture is larger than 5 MB.');
		}

		return $file->getContent();
	}
}
