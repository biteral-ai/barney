<?php

declare(strict_types=1);

namespace App\Hosts\Presentation\Http;

use App\Hosts\Application\Command\RemoveHostImageCommand;
use App\Hosts\Application\Command\SetHostImageCommand;
use App\Shared\Application\Bus\CommandBus;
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
 * Hosts, Presentation: a host's picture, uploaded or removed from its settings page
 * (Hosts:ImageField). Back to that page, with why when the picture was refused.
 */
final readonly class HostImageController
{
	public const string CSRF_ID = 'hosts.image';

	public function __construct(
		private CommandBus $commands,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
	) {
	}

	#[Route('/settings/hosts/{key}/image', name: 'hosts_image', methods: ['POST'])]
	public function __invoke(Request $request, string $key): RedirectResponse
	{
		$this->guard->check($request, self::CSRF_ID);
		try {
			if ('remove' === $request->request->getString('action')) {
				$this->commands->dispatch(new RemoveHostImageCommand($key));
			} else {
				$this->commands->dispatch(new SetHostImageCommand($key, UploadedPicture::from($request)));
			}
		} catch (NotFound) {
			throw new NotFoundHttpException('No such host.');
		} catch (DomainException|\InvalidArgumentException $refused) {
			$session = $request->getSession();
			if ($session instanceof FlashBagAwareSessionInterface) {
				$session->getFlashBag()->add('host-image', $refused->getMessage());
			}
		}

		return new RedirectResponse($this->urls->generate('settings_host', ['key' => $key]));
	}
}
