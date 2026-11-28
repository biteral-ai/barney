<?php

declare(strict_types=1);

namespace App\Access\Presentation\Http;

use App\Access\Application\Command\RemoveProfileImageCommand;
use App\Access\Application\Command\SetProfileImageCommand;
use App\Access\Application\Query\FindPersonQuery;
use App\Access\Application\Query\PersonView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Application\Port\Images;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Presentation\Http\FormGuard;
use App\Storage\Application\Query\StorageStatusQuery;
use App\Storage\Application\Query\StorageStatusView;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Access, Presentation: the signed-in person's own profile: who they are, and their profile image,
 * uploaded or removed. Without a bucket the image is greyed out, saying a bucket is needed.
 */
final readonly class ProfileController
{
	public const string CSRF_ID = 'access.profile';

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private FormGuard $guard,
		private Security $security,
		private UrlGeneratorInterface $urls,
		private Environment $twig,
	) {
	}

	#[Route('/profile', name: 'access_profile', methods: ['GET', 'POST'])]
	public function __invoke(Request $request): Response
	{
		$email = (string) $this->security->getUser()?->getUserIdentifier();
		$problem = null;
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			try {
				if ('remove' === $request->request->getString('action')) {
					$this->commands->dispatch(new RemoveProfileImageCommand($email));
				} else {
					$file = $request->files->get('picture');
					if (!$file instanceof UploadedFile || !$file->isValid()) {
						throw new \InvalidArgumentException('Choose a picture to upload (PNG, JPEG or WebP, 5 MB at most).');
					}
					if ($file->getSize() > Images::MAX_BYTES) {
						throw new \InvalidArgumentException('The picture is larger than 5 MB.');
					}
					$this->commands->dispatch(new SetProfileImageCommand($email, $file->getContent()));
				}

				return new RedirectResponse($this->urls->generate('access_profile'));
			} catch (DomainException|\InvalidArgumentException $refused) {
				$problem = $refused->getMessage();
			}
		}

		return new Response($this->twig->render('access/profile.html.twig', [
			'person' => $this->queries->ask(new FindPersonQuery($email), PersonView::class),
			'storageConnected' => $this->queries->ask(new StorageStatusQuery(), StorageStatusView::class)->connected,
			'problem' => $problem,
			'token' => self::CSRF_ID,
		]));
	}
}
