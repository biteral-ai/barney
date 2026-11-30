<?php

declare(strict_types=1);

namespace App\Providers\Presentation\Http;

use App\Providers\Application\Command\AddProviderCommand;
use App\Providers\Application\Command\CheckCredentialCommand;
use App\Providers\Application\Command\ConfigureProviderCommand;
use App\Providers\Application\Command\RemoveProviderCommand;
use App\Providers\Application\Command\SetProviderCredentialCommand;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Application\Query\FindProviderQuery;
use App\Providers\Application\Query\ListProvidersQuery;
use App\Providers\Application\Query\ProvidersView;
use App\Providers\Application\Query\ProviderView;
use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\ProviderKind;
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
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Providers, Presentation: Settings, Providers, and adding one
 * (docs/decisions/2026-11-30-providers-from-the-project.md). The section opens on its empty state.
 * + shows every kind of provider as a banner (any kind can be added again: one provider per
 * account); the chosen one asks only for a name, its own name by default, and its credential, of a
 * kind its program takes. Barney pins the version it was last tested with and lands on the
 * provider's page, which follows the check of the credential (CheckCredentialCommand) and lists the
 * models it found. A provider's page says how its credential stands (its last four characters,
 * checked when, or refused and why, a limit reached, the last turn refused and why), offers the
 * field only to reconnect or, folded, to replace it, checks it again, updates its program to the
 * version Barney was tested with when that is newer (never a typed version), removes it, and shows
 * its default model and the limits it last reported. Which provider a project uses is chosen with
 * the project (Settings, Projects); the model per message, in the box (Runs:Model).
 */
final readonly class ProvidersController
{
	public const string CSRF_ID = 'settings.providers';

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
		private Environment $twig,
		private TranslatorInterface $translator,
		private AgentPrograms $programs,
	) {
	}

	#[Route('/settings/providers', name: 'settings_providers', methods: ['GET'])]
	public function list(): Response
	{
		return $this->page('empty', ['provider' => null]);
	}

	/**
	 * The kinds of provider to add, as banners.
	 */
	#[Route('/settings/new/providers', name: 'settings_providers_new', methods: ['GET'])]
	public function choose(): Response
	{
		return $this->page('choose', ['provider' => null, 'kinds' => array_map(static fn (ProviderKind $kind): string => $kind->value, ProviderKind::cases())]);
	}

	/**
	 * The name and the credential of a new provider of one kind.
	 */
	#[Route('/settings/new/providers/{kind}', name: 'settings_providers_new_kind', methods: ['GET', 'POST'])]
	public function add(Request $request, string $kind): Response
	{
		$providerKind = ProviderKind::tryFrom($kind) ?? throw new NotFoundHttpException('No such kind of provider.');
		$problem = null;
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			try {
				$key = $this->commands->dispatch(new AddProviderCommand($kind, $request->request->getString('name'), $request->request->getString('credentialKind'), $request->request->getString('credential')));
				\assert(\is_string($key));

				return new RedirectResponse($this->urls->generate('settings_provider', ['key' => $key]));
			} catch (DomainException|\InvalidArgumentException|\RuntimeException $refused) {
				$problem = $refused->getMessage();
			}
		}
		$credentialKinds = array_map(static fn (CredentialKind $credential): string => $credential->value, $this->programs->for($providerKind)->credentialKinds());

		return $this->page('add', [
			'provider' => null,
			'kind' => $kind,
			'credentialKinds' => $credentialKinds,
			'problem' => $problem,
			'form' => [
				'name' => $request->request->getString('name', $this->translator->trans('settings.providers.choice.'.$kind.'.title')),
				'credentialKind' => $request->request->getString('credentialKind', $credentialKinds[0]),
			],
		]);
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
				match ($request->request->getString('action')) {
					'check' => $this->commands->dispatch(new CheckCredentialCommand($key)),
					// Only to the version Barney was tested with: no version is typed.
					'update' => $this->commands->dispatch(new ConfigureProviderCommand($key, $provider->kind, $provider->newerVersion ?? throw new \InvalidArgumentException('The program is already at the version Barney was tested with.'))),
					default => $this->commands->dispatch(new SetProviderCredentialCommand($key, $request->request->getString('credentialKind'), $request->request->getString('credential'))),
				};

				return new RedirectResponse($this->urls->generate('settings_provider', ['key' => $key]));
			} catch (DomainException|\InvalidArgumentException|\RuntimeException $refused) {
				$problem = $refused->getMessage();
			}
		}

		return $this->page('provider', ['provider' => $provider, 'problem' => $problem]);
	}

	/**
	 * Removes the provider, once confirmed (the page's dialog); refused, with why, while a project
	 * uses it.
	 */
	#[Route('/settings/providers/{key}/remove', name: 'settings_provider_remove', methods: ['POST'])]
	public function remove(Request $request, string $key): Response
	{
		$this->guard->check($request, self::CSRF_ID);
		try {
			$provider = $this->queries->ask(new FindProviderQuery($key), ProviderView::class);
		} catch (DomainException) {
			throw new NotFoundHttpException('No such provider.');
		}
		try {
			$this->commands->dispatch(new RemoveProviderCommand($key));
		} catch (DomainException $refused) {
			return $this->page('provider', ['provider' => $provider, 'problem' => $refused->getMessage()]);
		}

		return new RedirectResponse($this->urls->generate('settings_providers'));
	}

	/**
	 * @param 'empty'|'choose'|'add'|'provider' $mode
	 * @param array<string, mixed>              $context
	 */
	private function page(string $mode, array $context): Response
	{
		$response = new Response($this->twig->render('settings/providers.html.twig', $context + [
			'mode' => $mode,
			'providers' => $this->queries->ask(new ListProvidersQuery(), ProvidersView::class)->providers,
			'problem' => null,
		]));
		$response->headers->set('Cache-Control', 'no-store');

		return $response;
	}
}
