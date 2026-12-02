<?php

declare(strict_types=1);

namespace App\Tests\Hosts\Presentation;

use App\Access\Infrastructure\Security\PersonUserProvider;
use App\Hosts\Application\Command\AddHostCommand;
use App\Hosts\Application\Port\DockerResult;
use App\Hosts\Application\Port\HostKeyScanner;
use App\Hosts\Application\Port\HostProbe;
use App\Hosts\Application\Port\ScannedHostKey;
use App\Hosts\Application\Port\WorkHosts;
use App\Hosts\Application\Query\FindHostQuery;
use App\Hosts\Application\Query\HostView;
use App\Hosts\Domain\Host\Host;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects how a new host's page follows the preparation script: it keeps asking while the
 * machine does not answer SSH or its Docker does not answer Barney's key with Sysbox, and offers to
 * continue only once it does, showing the machine's key; continuing, once the person said who
 * they are, trusts that key and checks
 * the host.
 */
final class PreparingAHostTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;

	private const string HOST_KEY = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIHostKeyOfTheMachine';
	private const string FINGERPRINT = 'SHA256:V5+T8xqGNKTe167dntp2V7HVH+67ljy/CqpLmsZcy0o';

	private KernelBrowser $browser;
	private bool $answers = false;
	private DockerResult $probeAnswer;

	/** @var array{email: string, password: string, secret: non-empty-string, recoveryCodes: list<string>} */
	private array $person;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		self::resetLimits();
		$this->probeAnswer = new DockerResult(255, '', 'Permission denied (publickey).');
		$container->set(WorkHosts::class, new class implements WorkHosts {
			public function docker(string $hostId, array $arguments, ?string $input = null, int $timeoutSeconds = 120, ?callable $onOutput = null, array $environment = [], ?callable $goesOn = null): DockerResult
			{
				return new DockerResult(0, '29.1|Debian GNU/Linux 13|io.containerd.runc.v2 runc sysbox-runc ', '');
			}
		});
		$container->set(HostKeyScanner::class, new readonly class($this) implements HostKeyScanner {
			public function __construct(private PreparingAHostTest $test)
			{
			}

			public function scan(string $address, int $port): ScannedHostKey
			{
				return $this->test->scan();
			}
		});
		$container->set(HostProbe::class, new readonly class($this) implements HostProbe {
			public function __construct(private PreparingAHostTest $test)
			{
			}

			public function probe(Host $host, string $hostKey, array $arguments, int $timeoutSeconds): DockerResult
			{
				return $this->test->probed($hostKey);
			}
		});
		$container->get(CommandBus::class)->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$this->person = self::person();
		$this->browser->loginUser($container->get(PersonUserProvider::class)->loadUserByIdentifier($this->person['email']));
	}

	public function scan(): ScannedHostKey
	{
		if (!$this->answers) {
			throw new \RuntimeException('Connection refused');
		}

		return new ScannedHostKey(self::HOST_KEY, self::FINGERPRINT);
	}

	public function probed(string $hostKey): DockerResult
	{
		self::assertSame(self::HOST_KEY, $hostKey, 'the probe trusts only the key the machine just answered with');

		return $this->probeAnswer;
	}

	public function testThePageWaitsForTheScriptAndOffersToContinueOnlyOnceItHasFinished(): void
	{
		$this->browser->request('GET', '/settings/hosts/sarge');
		self::assertSelectorExists('#host-preparation[data-controller=refresh]', 'no SSH yet: it keeps asking');
		self::assertSelectorNotExists('#host-preparation form');

		$this->answers = true;
		$this->browser->request('GET', '/settings/hosts/sarge');
		self::assertSelectorExists('#host-preparation[data-controller=refresh]', 'SSH answers, Barney\'s key not yet: it keeps asking');
		self::assertSelectorNotExists('#host-preparation form');

		$this->probeAnswer = new DockerResult(0, 'io.containerd.runc.v2 runc ', '');
		$this->browser->request('GET', '/settings/hosts/sarge');
		self::assertSelectorExists('#host-preparation[data-controller=refresh]', 'Docker answers without Sysbox: the script is still running');
		self::assertSelectorNotExists('#host-preparation form');

		$this->probeAnswer = new DockerResult(0, 'io.containerd.runc.v2 runc sysbox-runc ', '');
		$page = $this->browser->request('GET', '/settings/hosts/sarge');
		self::assertSelectorNotExists('#host-preparation[data-controller]', 'finished: it stops asking');
		self::assertSelectorTextContains('#host-preparation pre', self::FINGERPRINT, 'the machine\'s key is shown before it is trusted');

		$form = $page->filter('#host-preparation form')->form();
		$this->browser->submit($form);
		self::assertSelectorExists('.alert-danger', 'Not trusted without saying who asks: Barney\'s key and the projects\' private files go to the machine trusted');
		self::assertNull(self::getContainer()->get(QueryBus::class)->ask(new FindHostQuery('sarge'), HostView::class)->trustedFingerprint);
		$this->browser->request('POST', $form->getUri(), [...$form->getValues(), 'confirm_code' => self::codeFor($this->person['secret'])]);
		self::assertResponseRedirects('/settings/hosts/sarge');
		$host = self::getContainer()->get(QueryBus::class)->ask(new FindHostQuery('sarge'), HostView::class);
		self::assertSame(self::FINGERPRINT, $host->trustedFingerprint, 'continuing trusts the key shown');
		self::assertTrue($host->lastCheckOk, 'and checks the host');
	}
}
