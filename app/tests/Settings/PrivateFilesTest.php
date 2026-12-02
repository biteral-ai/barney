<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Access\Infrastructure\Security\PersonUserProvider;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Application\Query\EnvironmentView;
use App\Environments\Application\Query\ShowEnvironmentQuery;
use App\Environments\Domain\Environment\NeededFile;
use App\Environments\Domain\Environment\PrivateFile;
use App\Hosts\Application\Command\AddHostCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\Providers;
use App\Tests\Support\StandInContainers;
use App\Tests\Support\Steps;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects a project's private files (docs/decisions/2026-12-01-private-files.md), with the work
 * host replaced by a stand-in: the files the project needs that its repository does not hold are
 * told after the clone; a file kept is stored sealed, never shown again, and put in the clone at
 * the next step as it was typed; replacing one asks who the person is, and so do removing one and
 * changing the commands of a project that keeps some (a command can print them); the form that
 * adds a file never replaces one; one removed is no longer put there; a file larger than the cap
 * is refused.
 */
final class PrivateFilesTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;
	use Providers;
	use Steps;

	private const string SECRET = 'DB_PWD=hunter2-very-secret';

	private KernelBrowser $browser;

	private StandInContainers $containers;

	/** @var array{email: string, password: string, secret: non-empty-string, recoveryCodes: list<string>} */
	private array $person;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		self::resetLimits();
		$this->containers = new StandInContainers();
		$this->containers->files = [new NeededFile('app/.env', 'docker/docker-compose.yml', 'app/.env.example', "DB_HOST=mariadb\nDB_PASSWORD=\n"), new NeededFile('deployment/.env', template: 'deployment/.env.example')];
		self::getContainer()->set(ProjectContainers::class, $this->containers);
		$this->person = self::person();
		$this->browser->loginUser(self::getContainer()->get(PersonUserProvider::class)->loadUserByIdentifier($this->person['email']));
		self::provider();
		$commands = self::getContainer()->get(CommandBus::class);
		$commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'claude'));
		self::runStep('litmind', 'create');
		self::runStep('litmind', 'clone');
	}

	public function testTheFilesTheProjectNeedsAreToldAfterTheClone(): void
	{
		self::assertSame(['app/.env'], $this->environment()->missingFiles, 'Only what its Compose file reads is required');
		$this->browser->request('GET', '/settings/projects/litmind');
		self::assertSelectorTextContains('.paneFootNote', 'app/.env is missing', 'Said beside the action it stops');
		self::assertSelectorTextContains('.need.isMissing[open] textarea', 'DB_HOST=mariadb', 'Its row is unfolded, started from what the repository\'s template holds');

		$this->keep('app/.env', self::SECRET);
		self::assertSame([], $this->environment()->missingFiles, 'Kept by Barney');

		$this->containers->present = ['app/.env'];
		self::runStep('litmind', 'clone');
		self::assertSame(['app/.env', 'deployment/.env'], array_column($this->environment()->files, 'path'), 'A file Barney put in the clone is still one the project needs');
	}

	public function testAFileIsKeptSealedNeverShownAndPutInTheCloneAsTyped(): void
	{
		$this->keep('app/.env', "A=1\r\n".self::SECRET."\r\n");
		self::assertResponseRedirects('/settings/projects/litmind#private-files');

		$stored = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT private_files FROM environments_environment');
		self::assertIsString($stored);
		self::assertStringContainsString('app\\/.env', $stored);
		self::assertStringNotContainsString('hunter2', $stored, 'Sealed at rest');
		$this->browser->request('GET', '/settings/projects/litmind');
		self::assertStringNotContainsString('hunter2', (string) $this->browser->getResponse()->getContent(), 'Never shown again');

		$this->containers->written = [];
		self::runStep('litmind', 'clone');
		self::assertSame([['app/.env' => "A=1\n".self::SECRET."\n"]], $this->containers->written, 'In the clone at the next step, its lines as typed');
	}

	public function testReplacingAKeptFileAsksWhoThePersonIs(): void
	{
		$this->keep('app/.env', self::SECRET);

		$this->keep('app/.env', 'DB_PWD=changed', self::codeFor($this->person['secret']), false);
		self::assertSelectorTextContains('.alert-danger', 'replace it from its row', 'The form that adds a file never replaces one, whatever it carries');
		$this->keep('app/.env', 'DB_PWD=changed', null, true);
		self::assertSelectorExists('.alert-danger', 'Not replaced without confirming');
		$this->keep('app/.env', 'DB_PWD=changed', '000000', true);
		self::assertSelectorExists('.alert-danger', 'Not with a wrong code');
		$this->containers->written = [];
		self::runStep('litmind', 'clone');
		self::assertSame([['app/.env' => self::SECRET]], $this->containers->written);

		$this->keep('app/.env', 'DB_PWD=changed', self::codeFor($this->person['secret']), true);
		self::assertResponseRedirects();
		$this->containers->written = [];
		self::runStep('litmind', 'clone');
		self::assertSame([['app/.env' => 'DB_PWD=changed']], $this->containers->written);
	}

	public function testARemovedFileIsNoLongerPutInTheClone(): void
	{
		$this->keep('app/.env', self::SECRET);
		$this->browser->request('POST', '/settings/projects/litmind/files/remove?path=app/.env', ['_token' => $this->token()]);
		self::assertSelectorExists('.alert-danger', 'Not removed without confirming: removing one and adding it again would replace it unasked');
		self::assertSame([], $this->environment()->missingFiles, 'Still kept');
		$this->browser->request('POST', '/settings/projects/litmind/files/remove?path=app/.env', ['_token' => $this->token(), 'confirm_code' => self::codeFor($this->person['secret'])]);
		self::assertResponseRedirects();

		$this->containers->written = [];
		self::runStep('litmind', 'clone');
		self::assertSame([[]], $this->containers->written, 'The clone keeps no private file: the one there before is deleted');
		self::assertSame(['app/.env'], $this->environment()->missingFiles);
	}

	public function testAFileLargerThanTheCapOrOutsideTheCloneIsRefused(): void
	{
		$this->keep('app/.env', str_repeat('x', PrivateFile::MAX_BYTES + 1));
		self::assertSelectorExists('.alert-danger');
		$this->keep('../outside', self::SECRET);
		self::assertSelectorExists('.alert-danger');
		self::assertStringNotContainsString('hunter2', (string) $this->browser->getResponse()->getContent(), 'A refused file is not sent back');
		self::assertSame([], array_filter(array_column($this->environment()->files, 'savedAt')), 'Nothing kept');
	}

	public function testChangingTheCommandsOfAProjectThatKeepsPrivateFilesAsksWhoThePersonIs(): void
	{
		$commands = ['from' => 'custom', 'setup' => 'cat app/.env', 'start' => '', 'stop' => ''];
		$this->browser->request('POST', '/settings/projects/litmind/commands', ['_token' => $this->token(), ...$commands]);
		self::assertResponseRedirects('/settings/projects/litmind', null, 'With no private file kept, the commands are the owner\'s to change');

		$this->keep('app/.env', self::SECRET);
		$this->browser->request('POST', '/settings/projects/litmind/commands', ['_token' => $this->token(), ...$commands, 'setup' => 'cat app/.env; make init']);
		self::assertSelectorExists('.alert-danger', 'A command can print a private file: changing them asks who the person is');
		self::assertSame('cat app/.env', $this->environment()->setupCommand);

		$this->browser->request('POST', '/settings/projects/litmind/commands', ['_token' => $this->token(), ...$commands, 'setup' => 'make init', 'confirm_code' => self::codeFor($this->person['secret'])]);
		self::assertResponseRedirects('/settings/projects/litmind');
		self::assertSame('make init', $this->environment()->setupCommand);
	}

	private function keep(string $path, string $contents, ?string $code = null, bool $replace = false): void
	{
		$this->browser->request('POST', '/settings/projects/litmind/files', ['_token' => $this->token(), 'path' => $path, 'privateFile' => $contents, 'confirm_code' => $code ?? '', ...($replace ? ['replace' => '1'] : [])]);
	}

	private function token(): string
	{
		return (string) $this->browser->request('GET', '/settings/projects/litmind')->filter('.workspaceMain form input[name=_token]')->attr('value');
	}

	private function environment(): EnvironmentView
	{
		return self::getContainer()->get(QueryBus::class)->ask(new ShowEnvironmentQuery('litmind'), EnvironmentView::class);
	}
}
