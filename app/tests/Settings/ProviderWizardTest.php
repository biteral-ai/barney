<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Providers\Application\Query\FindProviderQuery;
use App\Providers\Application\Query\ListProvidersQuery;
use App\Providers\Application\Query\ModelView;
use App\Providers\Application\Query\ProvidersView;
use App\Providers\Application\Query\ProviderView;
use App\Providers\Infrastructure\Opencode\OpencodeGoogleProgram;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\Providers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Protects adding a provider (docs/decisions/2026-11-30-providers-from-the-project.md), with the
 * provider's answers replaced by stand-ins (the work runs at once in tests): a provider is added
 * from its name and key alone, at the version Barney was tested with, under a key of its own even
 * when another provider has the same name, and lands on its page; a credential its program cannot
 * take adds nothing; the key is checked with the provider right away and the account's models are
 * kept; the key is shown by its last characters only; a key the provider refuses is shown, in
 * the provider's words, until a new one, or the same one checked again, is let in; a provider that
 * cannot be reached keeps the models it listed last.
 */
final class ProviderWizardTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;
	use Providers;

	private const string KEY = 'AIzaSyThisIsNotARealKeyButLongEnough';

	private KernelBrowser $browser;

	/** @var \Closure(): MockResponse what Google's models listing answers next */
	private \Closure $listing;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		self::resetLimits();
		$this->listing = self::models(...);
		self::programsAnswering(function (string $method, string $url): MockResponse {
			if (str_starts_with($url, OpencodeGoogleProgram::MODELS)) {
				return ($this->listing)();
			}

			return new MockResponse((string) json_encode(['assets' => [['name' => OpencodeGoogleProgram::ASSET, 'digest' => 'sha256:'.str_repeat('a', 64)]]]));
		});
		self::signIn($this->browser);
	}

	public function testAProviderIsAddedFromItsNameAndKeyUnderAKeyOfItsOwn(): void
	{
		self::assertCount(2, $this->browser->request('GET', '/settings/new/providers')->filter('.providerChoice'), 'Every kind can be added, again and again');

		self::assertSame('/settings/providers/gemini', $this->add('Gemini', 'api-key', self::KEY));
		self::assertSame('/settings/providers/gemini-2', $this->add('Gemini', 'api-key', self::KEY), 'A second account of the same name gets a key of its own');

		$providers = $this->providers();
		self::assertSame('Gemini', $providers['gemini-2']->name);
		self::assertSame('1.19.6', $providers['gemini-2']->version, 'The version Barney was tested with');
		self::assertSame('api-key', $providers['gemini-2']->credentialKind);
	}

	public function testACredentialTheProgramCannotTakeAddsNothing(): void
	{
		self::assertNull($this->add('Gemini', 'subscription-token', self::KEY));
		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.alert-danger');
		self::assertArrayNotHasKey('gemini', $this->providers());
	}

	public function testTheKeyIsCheckedAtOnceAndTheAccountsModelsKept(): void
	{
		$this->add('Gemini', 'api-key', self::KEY);

		$provider = $this->provider();
		self::assertNull($provider->checkingSince, 'The check ended');
		self::assertNotNull($provider->modelsListedAt);
		$current = [];
		foreach ($provider->models as $model) {
			$current[$model->id] = $model->current;
		}
		self::assertSame(['gemini-4-neon' => true, 'gemini-3-neon' => false], $current);
		self::assertSame(2097152, $provider->models[0]->contextWindow);

		$this->browser->request('GET', '/settings/providers/gemini');
		self::assertSelectorTextContains('.workspaceMain table tbody tr:first-child', 'Gemini 4 Neon', 'The current model first');
		self::assertSelectorTextContains('.workspaceMain table tbody tr:first-child', '2.1M', 'Its context, short');
	}

	public function testTheKeyIsShownByItsLastCharactersOnly(): void
	{
		$this->add('Gemini', 'api-key', self::KEY);

		self::assertSame('ough', $this->provider()->credentialHint);
		$page = $this->browser->request('GET', '/settings/providers/gemini')->html();
		self::assertStringContainsString('…ough', $page);
		self::assertStringNotContainsString(self::KEY, $page, 'The key itself never reaches a page');
	}

	public function testAKeyTheProviderRefusesIsShownUntilANewOneIsLetIn(): void
	{
		$this->listing = static fn (): MockResponse => new MockResponse('{"error":{"code":400,"message":"API key not valid. Please pass a valid API key.","status":"INVALID_ARGUMENT"}}', ['http_code' => 400]);
		$this->add('Gemini', 'api-key', self::KEY);
		self::assertNotNull($this->provider()->credentialRefusedAt, 'A refused key is shown');
		self::assertStringContainsString('API key not valid', (string) $this->provider()->credentialProblem, 'in the provider\'s own words');
		self::assertSame([], $this->provider()->models);

		$this->listing = self::models(...);
		$this->browser->request('POST', '/settings/providers/gemini', ['_token' => $this->token(), 'credentialKind' => 'api-key', 'credential' => 'AIzaSyAnotherKeyThatIsAlsoNotReal']);

		self::assertNull($this->provider()->credentialRefusedAt, 'The new key was let in');
		self::assertCount(2, $this->provider()->models);
	}

	public function testAKeyRefusedForAWhileIsLetInAgainWhenCheckedAgain(): void
	{
		$this->listing = static fn (): MockResponse => new MockResponse('{"error":{"code":403,"status":"PERMISSION_DENIED"}}', ['http_code' => 403]);
		$this->add('Gemini', 'api-key', self::KEY);
		self::assertNotNull($this->provider()->credentialRefusedAt);

		$this->listing = self::models(...);
		$this->browser->request('POST', '/settings/providers/gemini', ['_token' => $this->token(), 'action' => 'check']);

		self::assertNull($this->provider()->credentialRefusedAt, 'The same key, let in again, is no longer shown refused');
	}

	public function testAProviderThatCannotBeReachedKeepsTheModelsItListedLast(): void
	{
		$this->add('Gemini', 'api-key', self::KEY);
		$this->listing = static fn (): MockResponse => new MockResponse('', ['http_code' => 503]);
		$this->browser->request('POST', '/settings/providers/gemini', ['_token' => $this->token(), 'action' => 'check']);

		$provider = $this->provider();
		self::assertNull($provider->checkingSince, 'A check that fails still ends');
		self::assertStringContainsString('503', (string) $provider->checkProblem);
		self::assertNull($provider->credentialRefusedAt, 'Not reaching the provider is not a refusal');
		self::assertSame(['gemini-4-neon', 'gemini-3-neon'], array_map(static fn (ModelView $model): string => $model->id, $provider->models), 'The last listing stays');
	}

	private static function models(): MockResponse
	{
		return new MockResponse((string) json_encode(['models' => [
			['name' => 'models/gemini-4-neon', 'displayName' => 'Gemini 4 Neon', 'inputTokenLimit' => 2097152, 'supportedGenerationMethods' => ['generateContent']],
			['name' => 'models/gemini-3-neon', 'displayName' => 'Gemini 3 Neon', 'inputTokenLimit' => 1048576, 'supportedGenerationMethods' => ['generateContent']],
		]]));
	}

	/**
	 * Fills the name and credential of a new Gemini provider; answers where it went next, or null
	 * when it stayed on the form.
	 */
	private function add(string $name, string $credentialKind, string $credential): ?string
	{
		$crawler = $this->browser->request('GET', '/settings/new/providers/opencode-google');
		$token = $crawler->filter('.workspaceMain form input[name=_token]')->attr('value');
		$this->browser->request('POST', '/settings/new/providers/opencode-google', ['_token' => $token, 'name' => $name, 'credentialKind' => $credentialKind, 'credential' => $credential]);
		$response = $this->browser->getResponse();

		return $response->isRedirect() ? $response->headers->get('Location') : null;
	}

	private function token(): string
	{
		return (string) $this->browser->request('GET', '/settings/providers/gemini')->filter('.workspaceMain form input[name=_token]')->attr('value');
	}

	private function provider(): ProviderView
	{
		return self::getContainer()->get(QueryBus::class)->ask(new FindProviderQuery('gemini'), ProviderView::class);
	}

	/**
	 * @return array<string, ProviderView>
	 */
	private function providers(): array
	{
		$byKey = [];
		foreach (self::getContainer()->get(QueryBus::class)->ask(new ListProvidersQuery(), ProvidersView::class)->providers as $provider) {
			$byKey[$provider->key] = $provider;
		}

		return $byKey;
	}
}
