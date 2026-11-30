<?php

declare(strict_types=1);

namespace App\Storage\Presentation\Http;

use App\Access\Application\Command\ConfirmIdentityCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Presentation\Http\FormGuard;
use App\Storage\Application\Command\ConnectStorageCommand;
use App\Storage\Application\Command\DisconnectStorageCommand;
use App\Storage\Application\Query\StorageStatusQuery;
use App\Storage\Application\Query\StorageStatusView;
use App\Storage\Application\Query\StorageUsageQuery;
use App\Storage\Application\Query\StorageUsageView;
use App\Storage\Domain\Connection\StorageService;
use App\Storage\Domain\StorageNotConnected;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Storage, Presentation: Settings, Storage. The person first picks the service that holds the
 * bucket (`?service=`; a connected bucket opens on its own), then fills that service's form: what
 * identifies the bucket there, its name, the keys and an optional folder inside it. Saving checks the bucket first (a file written, read back
 * and removed); a bucket that fails is not saved, and the page says why. The secret is never shown
 * back; left empty when changing, the stored one is kept.
 */
final readonly class StorageController
{
	public const string CSRF_ID = 'settings.storage';

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
		private Environment $twig,
		private Security $security,
	) {
	}

	#[Route('/settings/storage', name: 'settings_storage', methods: ['GET', 'POST'])]
	public function __invoke(Request $request): Response
	{
		$problem = null;
		$form = [];
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			try {
				// Another bucket would receive every backup, the installation's key with it.
				$this->commands->dispatch(new ConfirmIdentityCommand((string) $this->security->getUser()?->getUserIdentifier(), $request->request->getString('confirm_password'), $request->request->getString('confirm_code')));
				if ('disconnect' === $request->request->getString('action')) {
					$this->commands->dispatch(new DisconnectStorageCommand());
					$this->flash($request, 'settings.storage.disconnected');
				} else {
					$form = $request->request->all();
					$endpoint = trim($request->request->getString('endpoint'));
					$this->commands->dispatch(new ConnectStorageCommand(
						$request->request->getString('service'),
						'' === $endpoint ? null : $endpoint,
						$request->request->getString('region'),
						$request->request->getString('account'),
						$request->request->getString('bucket'),
						$request->request->getString('accessKeyId'),
						$request->request->getString('secret'),
						$request->request->getBoolean('pathStyle'),
						$request->request->getString('prefix'),
					));
					$this->flash($request, 'settings.storage.connected');
				}

				return new RedirectResponse($this->urls->generate('settings_storage'));
			} catch (DomainException|\InvalidArgumentException|\RuntimeException $refused) {
				$problem = $refused->getMessage();
			}
		}
		unset($form['secret'], $form['_token']);
		$storage = $this->queries->ask(new StorageStatusQuery(), StorageStatusView::class);
		$service = StorageService::tryFrom($request->query->getString('service'))
			?? StorageService::tryFrom(\is_string($form['service'] ?? null) ? $form['service'] : '')
			?? (null === $storage->service ? null : StorageService::tryFrom($storage->service));
		$usage = null;
		if ($storage->connected) {
			try {
				$usage = $this->queries->ask(new StorageUsageQuery(), StorageUsageView::class);
			} catch (StorageNotConnected) {
			}
		}
		$response = new Response($this->twig->render('settings/storage.html.twig', [
			'storage' => $storage,
			'usage' => $usage,
			'service' => $service?->value,
			'services' => array_map(static fn (StorageService $each): string => $each->value, StorageService::cases()),
			'problem' => $problem,
			'form' => $form,
		]));
		$response->headers->set('Cache-Control', 'no-store');

		return $response;
	}

	private function flash(Request $request, string $message): void
	{
		$session = $request->getSession();
		if ($session instanceof FlashBagAwareSessionInterface) {
			$session->getFlashBag()->add('storage', $message);
		}
	}
}
