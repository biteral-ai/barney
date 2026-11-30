<?php

declare(strict_types=1);

namespace App\Tests\Providers\Presentation;

use App\Projects\Application\Command\AddProjectCommand;
use App\Providers\Application\Command\ReportCredentialCommand;
use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\Provider;
use App\Providers\Domain\Provider\ProviderId;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\Providers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Protects how the owner learns that a provider refused its token (expired or revoked): a red link
 * in the left column, on every page, to the provider's page, which says so above the field; pasting
 * a new token the provider lets in ends it.
 */
final class RefusedCredentialTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;
	use Providers;

	private KernelBrowser $browser;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		self::resetLimits();
		self::programsAnswering(static fn (): MockResponse => new MockResponse((string) json_encode(['data' => [['id' => 'claude-sonnet-5-5', 'display_name' => 'Claude Sonnet 5.5', 'created_at' => '2026-10-01T00:00:00Z']], 'has_more' => false])));
		$provider = Provider::add(ProviderId::generate(), 'claude', 'Claude', ProviderKind::ClaudeCode, '1.0.0', str_repeat('a', 64), new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
		$provider->setCredential(CredentialKind::SubscriptionToken, 'encrypted');
		self::getContainer()->get(ProviderRepository::class)->add($provider);
		$commands = self::getContainer()->get(CommandBus::class);
		$commands->dispatch(new ReportCredentialCommand('claude', true));
		$project = $commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		\assert($project instanceof ProjectId);
		self::signIn($this->browser);
		$this->browser->submit($this->browser->request('GET', '/dashboard')->filter('.projectChoiceItem[value="'.$project->toString().'"]')->form());
	}

	public function testTheLeftColumnLeadsToTheProviderUntilANewTokenIsPasted(): void
	{
		$refused = $this->browser->request('GET', '/jobs/new')->filter('a.usageRefused');
		self::assertCount(1, $refused, 'shown on any page');
		self::assertSame('Claude: token refused', $refused->filter('.usageLabel')->text());

		$page = $this->browser->click($refused->link());
		self::assertSelectorTextContains('.alert-danger', 'Claude refused this token');

		// Its form holds a field per kind of credential, the hidden kind's disabled: a browser sends
		// only the one shown.
		$form = $page->filter('input[name=credential]')->first()->closest('form')?->form();
		self::assertNotNull($form);
		$this->browser->request('POST', '/settings/providers/claude', ['credential' => 'sk-ant-oat01-anewtokenthatislongenough'] + $form->getPhpValues());
		self::assertResponseRedirects('/settings/providers/claude');
		$this->browser->followRedirect();
		self::assertSelectorNotExists('.alert-danger', 'a new token ends the refusal');
		self::assertSelectorNotExists('a.usageRefused');
	}
}
