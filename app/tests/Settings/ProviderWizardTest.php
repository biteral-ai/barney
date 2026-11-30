<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Environments\Application\Command\CloneRepositoryCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\CreateEnvironmentCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Hosts\Application\Command\AddHostCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Providers\Application\Command\ConfigureProviderCommand;
use App\Providers\Application\Command\SetProviderCredentialCommand;
use App\Providers\Application\Port\AgentProgram;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Application\Query\ListProvidersQuery;
use App\Providers\Application\Query\ProvidersView;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Infrastructure\ClaudeCode\ClaudeCodeProgram;
use App\Providers\Infrastructure\Opencode\OpencodeGoogleProgram;
use App\Runs\Application\Port\TurnRunner;
use App\Runs\Application\Query\ProviderCheckQuery;
use App\Runs\Application\Query\ProviderCheckView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\StandInContainers;
use App\Tests\Support\StandInRunner;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Protects the wizard that adds a provider, with the work host and the AI program replaced by
 * stand-ins (the work runs at once in tests): a provider is added from its name and key alone, at
 * the version Barney was tested with, under a key of its own even when another provider has the
 * same name; a credential its program cannot take adds nothing; the projects chosen switch to it
 * with their container rebuilt and the stage they reached kept; the check asks the provider in one
 * of them and keeps its answer, and a rebuild that failed fails the check.
 */
final class ProviderWizardTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;

	private const string KEY = 'AIzaSyThisIsNotARealKeyButLongEnough';

	private KernelBrowser $browser;

	private StandInContainers $containers;

	private StandInRunner $runner;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		self::resetLimits();
		$this->containers = new StandInContainers();
		$this->runner = new StandInRunner();
		$this->runner->answer = '{"type":"step_start","sessionID":"ses_A1b2C3d4E5","part":{"type":"step-start"}}'."\n".'{"type":"text","sessionID":"ses_A1b2C3d4E5","part":{"type":"text","text":"Ready."}}'."\n".'{"type":"step_finish","sessionID":"ses_A1b2C3d4E5","part":{"type":"step-finish","reason":"stop","tokens":{"input":9,"output":2,"reasoning":1,"cache":{"read":0,"write":0}}}}'."\n";
		$container = self::getContainer();
		$container->set(ProjectContainers::class, $this->containers);
		$container->set(TurnRunner::class, $this->runner);
		$manifest = static fn (): MockResponse => new MockResponse((string) json_encode(['platforms' => ['linux-x64' => ['checksum' => str_repeat('b', 64)]]]));
		$release = static fn (): MockResponse => new MockResponse((string) json_encode(['assets' => [['name' => OpencodeGoogleProgram::ASSET, 'digest' => 'sha256:'.str_repeat('a', 64)]]]));
		$container->set(AgentPrograms::class, new class(new ClaudeCodeProgram(new MockHttpClient($manifest)), new OpencodeGoogleProgram(new MockHttpClient($release))) implements AgentPrograms {
			public function __construct(
				private ClaudeCodeProgram $claude,
				private OpencodeGoogleProgram $gemini,
			) {
			}

			public function for(ProviderKind $kind): AgentProgram
			{
				return ProviderKind::ClaudeCode === $kind ? $this->claude : $this->gemini;
			}
		});

		$commands = $container->get(CommandBus::class);
		$commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$commands->dispatch(new ConfigureProviderCommand('claude', 'claude-code', '2.1.289'));
		$commands->dispatch(new SetProviderCredentialCommand('claude', 'subscription-token', 'sk-ant-oat01-thisisnotarealtokenbutlongenough'));
		$commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'claude'));
		$commands->dispatch(new CreateEnvironmentCommand('litmind'));
		$commands->dispatch(new CloneRepositoryCommand('litmind'));
		self::signIn($this->browser);
	}

	public function testAProviderIsAddedFromItsNameAndKeyUnderAKeyOfItsOwn(): void
	{
		self::assertCount(2, $this->browser->request('GET', '/settings/new/providers')->filter('.providerChoice'), 'Every kind can be added, again and again');

		self::assertSame('/settings/providers/gemini/setup', $this->add('Gemini', 'api-key', self::KEY));
		self::assertSame('/settings/providers/gemini-2/setup', $this->add('Gemini', 'api-key', self::KEY), 'A second account of the same name gets a key of its own');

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

	public function testTheChosenProjectsSwitchAndTheProviderIsChecked(): void
	{
		$this->add('Gemini', 'api-key', self::KEY);
		$form = $this->browser->request('GET', '/settings/providers/gemini/setup')->selectButton('Install')->form();
		$boxes = $form['projects'];
		$box = \is_array($boxes) ? ($boxes[0] ?? null) : null;
		self::assertInstanceOf(\Symfony\Component\DomCrawler\Field\ChoiceFormField::class, $box);
		self::assertSame('Uses claude now, will be rebuilt with Gemini', trim($this->browser->getCrawler()->filter('.form-check-description')->text()));
		$box->tick();
		$this->browser->submit($form);
		self::assertResponseRedirects('/settings/providers/gemini/setup?projects=litmind');

		$environment = self::getContainer()->get(QueryBus::class)->ask(new ShowEnvironmentQuery('litmind'), EnvironmentView::class);
		self::assertSame('gemini', $environment->provider);
		self::assertSame('cloned', $environment->stage, 'The clone is kept: no new deploy key, no new clone');
		self::assertCount(2, $this->containers->created, 'The container was built again, with the new program');

		$check = $this->check();
		self::assertSame('finished', $check->status);
		self::assertSame('Ready.', $check->reply);
		self::assertSame('litmind', $check->project);
		self::assertSame(12, $check->tokens);

		$this->browser->followRedirect();
		self::assertSelectorTextContains('.barneyStatus', 'Litmind: installed');
	}

	public function testARebuildThatFailedFailsTheCheck(): void
	{
		$this->add('Gemini', 'api-key', self::KEY);
		$this->containers->failure = 'The image could not be built.';
		$this->browser->request('POST', '/settings/providers/gemini/setup', ['_token' => $this->token(), 'action' => 'install', 'projects' => ['litmind']]);

		$check = $this->check();
		self::assertSame('failed', $check->status);
		self::assertStringContainsString('The image could not be built.', (string) $check->failure);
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
		return (string) $this->browser->request('GET', '/settings/providers/gemini/setup')->filter('.workspaceMain form input[name=_token]')->attr('value');
	}

	/**
	 * @return array<string, \App\Providers\Application\Query\ProviderView>
	 */
	private function providers(): array
	{
		$byKey = [];
		foreach (self::getContainer()->get(QueryBus::class)->ask(new ListProvidersQuery(), ProvidersView::class)->providers as $provider) {
			$byKey[$provider->key] = $provider;
		}

		return $byKey;
	}

	private function check(): ProviderCheckView
	{
		return self::getContainer()->get(QueryBus::class)->ask(new ProviderCheckQuery('gemini'), ProviderCheckView::class);
	}
}
