<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Environments\Application\Port\ProjectContainers;
use App\Hosts\Application\Command\AddHostCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\Providers;
use App\Tests\Support\StandInContainers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects the Settings screens: a stranger reaches none of them, each renders for a signed-in
 * person and opens on what it holds, never on a form that adds (owner, 2026-11-29), a form without
 * its token changes nothing, and adding a project through the wizard
 * builds its environment and shows the deploy key to add (with the host replaced by a stand-in;
 * the work runs at once in tests).
 */
final class SettingsWizardsTest extends WebTestCase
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
		self::getContainer()->set(ProjectContainers::class, new StandInContainers());
	}

	public function testAStrangerReachesNoSettings(): void
	{
		foreach (['/settings', '/settings/projects', '/settings/hosts', '/settings/providers', '/settings/instructions', '/settings/people', '/settings/new/projects', '/settings/new/hosts', '/settings/new/providers', '/settings/new/instructions', '/settings/new/people'] as $address) {
			$this->browser->request('GET', $address);
			self::assertResponseRedirects('/sign-in', null, $address);
		}
	}

	public function testEveryPageLoadsOnlyFromBarneyAndCannotBeFramed(): void
	{
		$this->browser->request('GET', '/sign-in');
		$policy = (string) $this->browser->getResponse()->headers->get('Content-Security-Policy');
		self::assertStringContainsString("img-src 'self' data: blob:", $policy, 'An image an agent wrote is never fetched from elsewhere');
		self::assertStringContainsString("frame-ancestors 'none'", $policy);
		self::assertSame(1, preg_match("/'nonce-([A-Za-z0-9_-]+)'/", $policy, $nonce));
		foreach ($this->browser->getCrawler()->filter('script') as $script) {
			\assert($script instanceof \DOMElement);
			self::assertSame($nonce[1], $script->getAttribute('nonce'), 'Every script of the page is its own');
		}
		self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
		self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
	}

	public function testEverySectionOpens(): void
	{
		self::signIn($this->browser);
		foreach (['/settings/projects', '/settings/hosts', '/settings/providers', '/settings/instructions', '/settings/people'] as $address) {
			$this->browser->request('GET', $address);
			self::assertResponseIsSuccessful($address);
			self::assertSelectorNotExists('.workspaceMain form[method=post]', $address.' opens on a form');
			// Adding a provider starts with the choice of kind; its form comes once one is chosen.
			$this->browser->request('GET', '/settings/providers' === $address ? '/settings/new/providers/claude-code' : str_replace('/settings/', '/settings/new/', $address));
			self::assertResponseIsSuccessful($address.', adding');
			self::assertSelectorExists('.workspaceMain form[method=post]', $address.', adding');
		}
	}

	public function testAFormWithoutItsTokenChangesNothing(): void
	{
		self::signIn($this->browser);
		$this->browser->request('POST', '/settings/new/people', ['email' => 'mallory@example.test', 'name' => 'Mallory']);
		self::assertResponseStatusCodeSame(400);
		$this->browser->request('GET', '/settings/people');
		self::assertSelectorTextNotContains('body', 'mallory@example.test');
	}

	public function testAddingAProjectBuildsItsEnvironmentAndAsksForTheDeployKey(): void
	{
		self::signIn($this->browser);
		self::getContainer()->get(CommandBus::class)->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		self::provider();

		$form = $this->browser->request('GET', '/settings/new/projects')->filter('.workspaceMain form[method=post]')->last()->form([
			'repository' => 'https://github.com/litmind/litmind-web',
			'host' => 'sarge',
		]);
		$this->browser->submit($form);
		self::assertResponseRedirects('/settings/projects/litmind-web', null, 'A project is called after its repository');

		$this->browser->followRedirect();
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('h1', 'litmind-web');
		self::assertSelectorTextContains('pre', 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIEYsaxEEO2i4 barney-litmind-web');
		self::assertSelectorExists('a[href="https://github.com/litmind/litmind-web/settings/keys/new"]');
	}

	public function testAHostsShortNameIsMadeFromItsName(): void
	{
		self::signIn($this->browser);
		foreach (['/settings/hosts/sarge', '/settings/hosts/sarge-2'] as $expected) {
			$form = $this->browser->request('GET', '/settings/new/hosts')->filter('.workspaceMain form[method=post]')->last()->form([
				'name' => 'Sarge',
				'address' => '192.0.2.1',
			]);
			$this->browser->submit($form);
			self::assertResponseRedirects($expected, null, 'a second host of the same name gets the next free key');
		}
	}
}
