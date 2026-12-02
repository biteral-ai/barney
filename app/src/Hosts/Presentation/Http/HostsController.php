<?php

declare(strict_types=1);

namespace App\Hosts\Presentation\Http;

use App\Access\Application\Command\ConfirmIdentityCommand;
use App\Hosts\Application\Command\AddHostCommand;
use App\Hosts\Application\Command\QueueHostCheckCommand;
use App\Hosts\Application\Command\RemoveHostCommand;
use App\Hosts\Application\Command\TrustHostKeyCommand;
use App\Hosts\Application\Port\ScannedHostKey;
use App\Hosts\Application\Query\FindHostQuery;
use App\Hosts\Application\Query\HostPreparation;
use App\Hosts\Application\Query\HostPreparationQuery;
use App\Hosts\Application\Query\HostsView;
use App\Hosts\Application\Query\HostView;
use App\Hosts\Application\Query\ListHostsQuery;
use App\Hosts\Application\Query\PreparationScript;
use App\Hosts\Application\Query\ScanHostKeyQuery;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\KeyFromName;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Hosts, Presentation: Settings, Hosts, and the wizard that sets one up: describe it, run the one
 * script on it as root, compare and trust its own key, check it can run environments. The host's
 * page shows whichever step it has reached.
 */
final readonly class HostsController
{
	public const string CSRF_ID = 'settings.hosts';

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
		private Environment $twig,
		private Security $security,
	) {
	}

	#[Route('/settings/hosts', name: 'settings_hosts', methods: ['GET'])]
	public function list(): Response
	{
		return new Response($this->twig->render('settings/hosts.html.twig', [
			'hosts' => $this->hosts(),
			'host' => null,
			'adding' => false,
			'problem' => null,
			'form' => [],
		]));
	}

	/**
	 * The form that adds a host, behind the list's + (a section opens on its empty state).
	 */
	#[Route('/settings/new/hosts', name: 'settings_hosts_new', methods: ['GET', 'POST'])]
	public function add(Request $request): Response
	{
		$problem = null;
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			$key = KeyFromName::make($request->request->getString('name'), 'host', fn (string $key): bool => \in_array($key, array_map(static fn (HostView $host): string => $host->key, $this->hosts()), true));
			try {
				$this->commands->dispatch(new AddHostCommand($key, $request->request->getString('name'), $request->request->getString('address'), $request->request->getInt('port', 22), $request->request->getString('user', 'barney')));

				return new RedirectResponse($this->urls->generate('settings_host', ['key' => $key]));
			} catch (DomainException|\InvalidArgumentException $refused) {
				$problem = $refused->getMessage();
			}
		}

		return new Response($this->twig->render('settings/hosts.html.twig', [
			'hosts' => $this->hosts(),
			'host' => null,
			'adding' => true,
			'problem' => $problem,
			'form' => $request->request->all(),
		]));
	}

	#[Route('/settings/hosts/{key}', name: 'settings_host', methods: ['GET', 'POST'])]
	public function host(Request $request, string $key): Response
	{
		$host = $this->find($key);
		$problem = null;
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			try {
				if ('trust' === $request->request->getString('step')) {
					// Trusting a machine hands it Barney's key for it and whatever is sent there later: the
					// person says who they are first.
					$this->commands->dispatch(new ConfirmIdentityCommand((string) $this->security->getUser()?->getUserIdentifier(), $request->request->getString('confirm_password'), $request->request->getString('confirm_code')));
					$scanned = $this->queries->ask(new ScanHostKeyQuery($key), ScannedHostKey::class);
					if (!hash_equals($scanned->fingerprint, $request->request->getString('fingerprint'))) {
						throw new \RuntimeException('The machine now answers with another key than the one shown. Nothing was trusted; read it again.');
					}
					$this->commands->dispatch(new TrustHostKeyCommand($key, $scanned->key, $scanned->fingerprint));
				}
				if (\in_array($request->request->getString('step'), ['trust', 'check'], true)) {
					$this->commands->dispatch(new QueueHostCheckCommand($key));
				}

				return new RedirectResponse($this->urls->generate('settings_host', ['key' => $key]));
			} catch (DomainException|\RuntimeException $failed) {
				$problem = $failed->getMessage();
			}
		}

		// Until its key is trusted, the page follows the preparation script (it refreshes itself until
		// the machine is ready, then offers to continue).
		$preparation = null === $host->trustedFingerprint ? $this->queries->ask(new HostPreparationQuery($key), HostPreparation::class) : null;

		return new Response($this->twig->render('settings/hosts.html.twig', [
			'hosts' => $this->hosts(),
			'host' => $host,
			'adding' => false,
			'script' => PreparationScript::for($host),
			'revoke' => PreparationScript::revoke($host),
			'preparation' => $preparation,
			'problem' => $problem,
			'form' => [],
		]));
	}

	/**
	 * Forgets the host, once confirmed (the page's dialog); refused, with why, while a project's
	 * environment is on it.
	 */
	#[Route('/settings/hosts/{key}/remove', name: 'settings_host_remove', methods: ['POST'])]
	public function remove(Request $request, string $key): Response
	{
		$this->guard->check($request, self::CSRF_ID);
		$this->find($key);
		try {
			$this->commands->dispatch(new RemoveHostCommand($key));
		} catch (DomainException $refused) {
			$session = $request->getSession();
			if ($session instanceof FlashBagAwareSessionInterface) {
				$session->getFlashBag()->add('host_remove', $refused->getMessage());
			}

			return new RedirectResponse($this->urls->generate('settings_host', ['key' => $key]));
		}

		return new RedirectResponse($this->urls->generate('settings_hosts'));
	}

	/**
	 * @return list<HostView>
	 */
	private function hosts(): array
	{
		return $this->queries->ask(new ListHostsQuery(), HostsView::class)->hosts;
	}

	private function find(string $key): HostView
	{
		try {
			return $this->queries->ask(new FindHostQuery($key), HostView::class);
		} catch (NotFound) {
			throw new NotFoundHttpException('No such host.');
		}
	}
}
