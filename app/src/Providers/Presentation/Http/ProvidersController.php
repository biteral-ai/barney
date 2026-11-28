<?php

declare(strict_types=1);

namespace App\Providers\Presentation\Http;

use App\Providers\Application\Command\ConfigureProviderCommand;
use App\Providers\Application\Command\SetProviderCredentialCommand;
use App\Providers\Application\Query\FindProviderQuery;
use App\Providers\Application\Query\ListProvidersQuery;
use App\Providers\Application\Query\ProvidersView;
use App\Providers\Application\Query\ProviderView;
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
 * Providers, Presentation: Settings, Providers. Adding one pins a version of its program (the
 * version Barney was last tested with is proposed); its page takes the credential, never showing
 * it back, and shows the limits it last reported.
 */
final readonly class ProvidersController
{
	public const string CSRF_ID = 'settings.providers';

	/** The version of Claude Code Barney was last tested with; proposed for a new provider. */
	public const string TESTED_VERSION = '2.1.289';

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
		private Environment $twig,
	) {
	}

	#[Route('/settings/providers', name: 'settings_providers', methods: ['GET', 'POST'])]
	public function list(Request $request): Response
	{
		$problem = null;
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			$key = $request->request->getString('key');
			try {
				$this->commands->dispatch(new ConfigureProviderCommand($key, $request->request->getString('kind', 'claude-code'), $request->request->getString('version'), $this->model($request)));

				return new RedirectResponse($this->urls->generate('settings_provider', ['key' => $key]));
			} catch (DomainException|\InvalidArgumentException|\RuntimeException $refused) {
				$problem = $refused->getMessage();
			}
		}

		return $this->page(null, $problem, $request->request->all());
	}

	#[Route('/settings/providers/{key}', name: 'settings_provider', methods: ['GET', 'POST'])]
	public function provider(Request $request, string $key): Response
	{
		try {
			$provider = $this->queries->ask(new FindProviderQuery($key), ProviderView::class);
		} catch (DomainException) {
			throw new NotFoundHttpException('No such provider.');
		}
		$problem = null;
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			try {
				if ($request->request->has('credential')) {
					$this->commands->dispatch(new SetProviderCredentialCommand($key, $request->request->getString('credentialKind'), $request->request->getString('credential')));
				} else {
					$this->commands->dispatch(new ConfigureProviderCommand($key, $provider->kind, $request->request->getString('version'), $this->model($request)));
				}

				return new RedirectResponse($this->urls->generate('settings_provider', ['key' => $key]));
			} catch (DomainException|\InvalidArgumentException|\RuntimeException $refused) {
				$problem = $refused->getMessage();
			}
		}

		return $this->page($provider, $problem, []);
	}

	/**
	 * @param array<string, mixed> $form
	 */
	private function page(?ProviderView $provider, ?string $problem, array $form): Response
	{
		$response = new Response($this->twig->render('settings/providers.html.twig', [
			'providers' => $this->queries->ask(new ListProvidersQuery(), ProvidersView::class)->providers,
			'provider' => $provider,
			'problem' => $problem,
			'form' => $form,
			'testedVersion' => self::TESTED_VERSION,
		]));
		$response->headers->set('Cache-Control', 'no-store');

		return $response;
	}

	private function model(Request $request): ?string
	{
		$model = trim($request->request->getString('model'));

		return '' === $model ? null : $model;
	}
}
