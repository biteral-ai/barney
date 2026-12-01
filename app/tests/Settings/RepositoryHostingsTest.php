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
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\Providers;
use App\Tests\Support\StandInContainers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects how a project's repository is reached (docs/decisions/2026-12-01-repository-hostings.md),
 * with the work host replaced by a stand-in (the work runs at once in tests): a repository given
 * by its page is cloned over SSH trusting its forge's published key and no key read from the
 * network; on a server of the owner's own the clone step only reads the server's key, nothing is
 * cloned until the owner confirms the fingerprint shown, another fingerprint is refused, and the
 * clone then trusts that key for that server and port only.
 */
final class RepositoryHostingsTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;
	use Providers;

	private const string GITHUB_KNOWN_HOSTS = 'github.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl';
	private const string SERVER_FINGERPRINT = 'SHA256:Q/McUqaeqJiRN7yp4rDrc4OKtoSnxOhnxh1AivHrf9g';

	private KernelBrowser $browser;

	private StandInContainers $containers;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		self::resetLimits();
		$this->containers = new StandInContainers();
		self::getContainer()->set(ProjectContainers::class, $this->containers);
		self::signIn($this->browser);
		self::provider();
		$commands = self::getContainer()->get(CommandBus::class);
		$commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
	}

	public function testARepositoryGivenByItsPageIsClonedOverSshTrustingItsForgesKey(): void
	{
		$this->describe('https://github.com/litmind/litmind-web');
		self::assertSame('git@github.com:litmind/litmind-web.git', $this->environment()->repository);

		self::getContainer()->get(CommandBus::class)->dispatch(new CloneRepositoryCommand('litmind'));

		self::assertSame([], $this->containers->keysRead, 'No key is read from the network for a forge');
		self::assertSame([self::GITHUB_KNOWN_HOSTS], $this->containers->cloned);
		self::assertSame('cloned', $this->environment()->stage);
	}

	public function testOnAServerOfOnesOwnNothingIsClonedUntilTheKeyShownIsConfirmed(): void
	{
		$this->describe('ssh://git@git.example.com:2222/srv/git/litmind.git');
		self::getContainer()->get(CommandBus::class)->dispatch(new CloneRepositoryCommand('litmind'));

		self::getContainer()->get(CommandBus::class)->dispatch(new CloneRepositoryCommand('litmind'));
		self::assertSame(['git.example.com:2222', 'git.example.com:2222'], $this->containers->keysRead, 'Asked again, the key is read again');
		self::assertSame([], $this->containers->cloned, 'Nothing is cloned with a key nobody confirmed');
		self::assertSame('created', $this->environment()->stage);
		$this->browser->request('GET', '/settings/projects/litmind');
		self::assertSelectorTextContains('.barneyFacts', self::SERVER_FINGERPRINT);

		$this->post(['action' => 'trust', 'fingerprint' => 'SHA256:2fDUa+HH5IEjsXBxiT4qV2ZtnBY8ccu5PxuB47HwCw4']);
		self::assertSelectorExists('.alert-danger');
		self::assertSame([], $this->containers->cloned, 'Another fingerprint than the one shown trusts nothing');

		$this->post(['action' => 'trust', 'fingerprint' => self::SERVER_FINGERPRINT]);
		self::assertResponseRedirects('/settings/projects/litmind');
		self::assertSame(['[git.example.com]:2222 '.$this->containers->serverKey], $this->containers->cloned);
		self::assertSame('cloned', $this->environment()->stage);
	}

	public function testAKeyConfirmedIsUsedAgainWithoutReadingIt(): void
	{
		$this->describe('git@git.example.com:litmind.git');
		self::getContainer()->get(CommandBus::class)->dispatch(new CloneRepositoryCommand('litmind'));
		$this->post(['action' => 'trust', 'fingerprint' => self::SERVER_FINGERPRINT]);

		self::getContainer()->get(CommandBus::class)->dispatch(new CloneRepositoryCommand('litmind'));

		self::assertSame(['git.example.com:22'], $this->containers->keysRead, 'The key was read once');
		self::assertSame(['git.example.com '.$this->containers->serverKey, 'git.example.com '.$this->containers->serverKey], $this->containers->cloned);
	}

	private function describe(string $repository): void
	{
		$commands = self::getContainer()->get(CommandBus::class);
		$commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', $repository, provider: 'claude'));
		$commands->dispatch(new CreateEnvironmentCommand('litmind'));
	}

	/**
	 * @param array<string, string> $fields
	 */
	private function post(array $fields): void
	{
		$token = $this->browser->request('GET', '/settings/projects/litmind')->filter('.workspaceMain form input[name=_token]')->attr('value');
		$this->browser->request('POST', '/settings/projects/litmind', ['_token' => $token, ...$fields]);
	}

	private function environment(): EnvironmentView
	{
		return self::getContainer()->get(QueryBus::class)->ask(new ShowEnvironmentQuery('litmind', false), EnvironmentView::class);
	}
}
