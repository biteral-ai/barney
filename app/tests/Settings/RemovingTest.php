<?php

declare(strict_types=1);

namespace App\Tests\Settings;

use App\Access\Infrastructure\Security\PersonUserProvider;
use App\Conversations\Application\Command\PostMessageCommand;
use App\Environments\Application\Command\CloneRepositoryCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\CreateEnvironmentCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Hosts\Application\Command\AddHostCommand;
use App\Instructions\Application\Command\WriteInstructionCommand;
use App\Jobs\Application\Command\CreateFolderCommand;
use App\Jobs\Application\Command\OpenJobCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Runs\Application\Port\TurnRunner;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\Providers;
use App\Tests\Support\StandInContainers;
use App\Tests\Support\StandInRunner;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects removing what Settings lists (docs/decisions/2026-11-30-removing-and-credentials.md),
 * with the host and the AI program replaced by stand-ins: a provider or a host a project still
 * uses is not removed, and says which project; removing a project asks who you are, is refused
 * while one of its turns is open, and takes everything Barney held of it (jobs, folders,
 * conversations, turns, instructions, environment, its container on the host) and nothing of
 * another project's.
 */
final class RemovingTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;
	use Providers;

	private KernelBrowser $browser;

	private StandInContainers $containers;

	/** @var array{email: string, password: string, secret: non-empty-string, recoveryCodes: list<string>} */
	private array $person;

	private string $litmind;

	private string $other;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		self::resetLimits();
		$this->containers = new StandInContainers();
		$container->set(ProjectContainers::class, $this->containers);
		$container->set(TurnRunner::class, new StandInRunner());
		self::provider('claude');
		self::provider('gemini', ProviderKind::OpencodeGoogle);
		$commands = $container->get(CommandBus::class);
		$commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		foreach (['litmind' => 'Litmind', 'other' => 'Other'] as $key => $name) {
			$id = $commands->dispatch(new AddProjectCommand($key, $name));
			\assert($id instanceof ProjectId);
			$this->{$key} = $id->toString();
			$commands->dispatch(new ConfigureEnvironmentCommand($key, 'sarge', 'git@github.com:litmind/'.$key.'.git', provider: 'claude'));
			$commands->dispatch(new CreateEnvironmentCommand($key));
			$commands->dispatch(new CloneRepositoryCommand($key));
			$job = $commands->dispatch(new OpenJobCommand($id->toString(), 'The feed fails', 'sentry'));
			\assert($job instanceof \Stringable);
			$commands->dispatch(new PostMessageCommand($id->toString(), $key, (string) $job, 'Ada', 'Why does the feed fail?'));
			$commands->dispatch(new CreateFolderCommand($id->toString(), 'Bugs'));
			$commands->dispatch(new WriteInstructionCommand($key, 'guide', 'style', 'Tabs.'));
		}
		$this->person = self::person();
		$this->browser->loginUser($container->get(PersonUserProvider::class)->loadUserByIdentifier($this->person['email']));
	}

	public function testAProviderInUseIsNotRemovedAndOneUnusedIs(): void
	{
		$this->browser->request('POST', '/settings/providers/claude/remove', ['_token' => $this->token('/settings/providers/claude')]);
		self::assertSelectorTextContains('.alert-danger', 'Litmind');
		self::assertNotNull(self::getContainer()->get(ProviderRepository::class)->findByKey('claude'));

		$this->browser->request('POST', '/settings/providers/gemini/remove', ['_token' => $this->token('/settings/providers/gemini')]);
		self::assertResponseRedirects('/settings/providers');
		self::assertNull(self::getContainer()->get(ProviderRepository::class)->findByKey('gemini'));
	}

	public function testAHostInUseIsNotRemovedAndOneUnusedIs(): void
	{
		self::getContainer()->get(CommandBus::class)->dispatch(new AddHostCommand('spare', 'Spare', '192.0.2.2'));

		$this->browser->request('POST', '/settings/hosts/sarge/remove', ['_token' => $this->token('/settings/hosts/sarge')]);
		$this->browser->followRedirect();
		self::assertSelectorTextContains('.alert-danger', 'Litmind');
		self::assertSame(2, $this->rows('hosts_host'));

		$this->browser->request('POST', '/settings/hosts/spare/remove', ['_token' => $this->token('/settings/hosts/spare')]);
		self::assertResponseRedirects('/settings/hosts');
		self::assertSame(1, $this->rows('hosts_host'));
	}

	public function testRemovingAProjectAsksWhoYouAre(): void
	{
		$this->remove('not my password', self::codeFor($this->person['secret']));

		self::assertSelectorExists('.alert-danger');
		self::assertSame(2, $this->rows('projects_project'));
		self::assertSame(1, $this->rows('jobs_job', $this->litmind));
	}

	public function testRemovingAProjectTakesEverythingItHeldAndNothingElse(): void
	{
		$this->remove($this->person['password'], self::codeFor($this->person['secret']));
		self::assertResponseRedirects('/settings/projects');

		self::assertSame(1, $this->rows('projects_project'));
		foreach (['jobs_job', 'jobs_folder', 'conversations_message', 'runs_turn', 'instructions_instruction', 'environments_environment'] as $table) {
			self::assertSame(0, $this->rows($table, $this->litmind), 'Nothing of the project is left in '.$table);
			self::assertGreaterThan(0, $this->rows($table, $this->other), 'Another project keeps its '.$table);
		}
		self::assertSame(['barney-litmind'], $this->containers->removed, 'Its container is removed from the host, and only its');
	}

	public function testAProjectIsNotRemovedWhileOneOfItsTurnsIsOpen(): void
	{
		$turns = self::getContainer()->get(TurnRepository::class);
		$turns->add(Turn::queue(TurnId::generate(), ProjectId::fromString($this->litmind), 'litmind', 'a-job', 'claude', 'Still waiting?', null, new \DateTimeImmutable()));

		$this->remove($this->person['password'], self::codeFor($this->person['secret']));

		self::assertSelectorExists('.alert-danger');
		self::assertSame(2, $this->rows('projects_project'));
		self::assertSame(1, $this->rows('environments_environment', $this->litmind), 'A refusal undoes the whole removal');
		self::assertSame([], $this->containers->removed);
	}

	private function remove(string $password, string $code): void
	{
		$this->browser->request('POST', '/settings/projects/litmind', ['_token' => $this->token('/settings/projects/litmind'), 'action' => 'remove', 'confirm_password' => $password, 'confirm_code' => $code]);
	}

	/**
	 * The token a page's remove button sends: its dialog's, or the project's removal form's.
	 */
	private function token(string $page): string
	{
		$crawler = $this->browser->request('GET', $page);
		$button = $crawler->filter('button[data-dialog-token-param]');

		return (string) (0 < $button->count() ? $button->attr('data-dialog-token-param') : $crawler->filter('.workspaceMain form input[name=_token]')->last()->attr('value'));
	}

	private function rows(string $table, ?string $projectId = null): int
	{
		$connection = self::getContainer()->get(Connection::class);
		$count = null === $projectId
			? $connection->fetchOne('SELECT COUNT(*) FROM '.$table)
			: $connection->fetchOne('SELECT COUNT(*) FROM '.$table.' WHERE project_id = ?', [$projectId]);

		\assert(is_numeric($count));

		return (int) $count;
	}
}
