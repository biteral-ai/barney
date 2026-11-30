<?php

declare(strict_types=1);

namespace App\Tests\Dashboard;

use App\Dashboard\Application\Query\FirstStep;
use App\Dashboard\Application\Query\FirstStepsQuery;
use App\Dashboard\Application\Query\FirstStepsView;
use App\Environments\Application\Command\CloneRepositoryCommand;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Command\CreateEnvironmentCommand;
use App\Environments\Application\Command\RunProjectCommandCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Hosts\Application\Command\AddHostCommand;
use App\Hosts\Domain\Host\HostKey;
use App\Hosts\Domain\Host\HostRepository;
use App\Jobs\Application\Command\OpenJobCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Providers\Application\Command\ConfigureProviderCommand;
use App\Providers\Application\Port\AgentProgram;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Infrastructure\ClaudeCode\ClaudeCodeProgram;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\StandInContainers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Protects the way to a first working project: until a job exists the dashboard welcomes with the
 * open step and its button instead of the map; the steps follow what exists (a host only once its check passed, a project only once it is
 * ready with a provider), the first not done is the one open, and the last one opens a job on the
 * ready project; once a job exists the steps are gone; until then, without a bucket, no picture
 * field is shown.
 */
final class FirstStepsTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;

	private KernelBrowser $browser;
	private CommandBus $commands;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		self::resetLimits();
		$container->set(ProjectContainers::class, new StandInContainers());
		$manifest = new MockResponse((string) json_encode(['platforms' => ['linux-x64' => ['checksum' => str_repeat('a', 64)]]]));
		$container->set(AgentPrograms::class, new class(new ClaudeCodeProgram(new MockHttpClient($manifest))) implements AgentPrograms {
			public function __construct(private ClaudeCodeProgram $program)
			{
			}

			public function for(ProviderKind $kind): AgentProgram
			{
				return $this->program;
			}
		});
		$this->commands = $container->get(CommandBus::class);
		self::signIn($this->browser);
	}

	public function testTheDashboardWelcomesWithTheOpenStepUntilAJobExists(): void
	{
		$page = $this->browser->request('GET', '/');
		self::assertResponseIsSuccessful();
		self::assertSelectorNotExists('[data-controller=dashboard]', 'no map while setting up');
		self::assertSame('1', trim($page->filter('.firstStep.isCurrent .firstStepMark')->text()));
		self::assertSame('/settings/new/hosts', $page->filter('.firstStep.isCurrent a.firstStepTitle')->attr('href'), 'the open step leads to where its button is');
		self::assertSame('/settings/new/hosts', $page->filter('.dashboardWelcome a.btn')->attr('href'), 'the welcome\'s button does the open step');

		$this->commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$page = $this->browser->request('GET', '/');
		self::assertSame('/settings/hosts/sarge', $page->filter('.dashboardWelcome a.btn')->attr('href'), 'a host added but not prepared: back to it');
		$hosts = self::getContainer()->get(HostRepository::class);
		$host = $hosts->findByKey(HostKey::fromString('sarge'));
		self::assertNotNull($host);
		$host->recordCheck(true, 'Docker', new \DateTimeImmutable());
		$hosts->save($host);
		$page = $this->browser->request('GET', '/');
		self::assertSame('/settings/new/providers', $page->filter('.dashboardWelcome a.btn')->attr('href'), 'then an AI provider');

		$this->commands->dispatch(new ConfigureProviderCommand('claude', 'claude-code', '2.1.289'));
		$project = $this->commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		self::assertInstanceOf(ProjectId::class, $project);
		$this->commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'claude'));
		$page = $this->browser->request('GET', '/');
		self::assertSame('/settings/projects/litmind', $page->filter('.dashboardWelcome a.btn')->attr('href'), 'then the project\'s page');

		$this->commands->dispatch(new CreateEnvironmentCommand('litmind'));
		$this->commands->dispatch(new CloneRepositoryCommand('litmind'));
		$this->commands->dispatch(new RunProjectCommandCommand('litmind', RunProjectCommandCommand::SETUP));
		$page = $this->browser->request('GET', '/');
		self::assertSame($project->toString(), $page->filter('.dashboardWelcome button[name=project]')->attr('value'), 'then a job on the ready project');

		$this->commands->dispatch(new OpenJobCommand($project->toString(), 'Castings filter by city', 'backlog'));
		$this->browser->request('GET', '/');
		self::assertSelectorNotExists('.dashboardWelcome');
		self::assertSelectorExists('[data-controller=dashboard]', 'once a job exists, the map');
	}

	public function testEachStepIsDoneByWhatExistsAndTheStepsGoOnceAJobExists(): void
	{
		self::assertSame(['host' => 'current', 'provider' => 'todo', 'project' => 'todo', 'ready' => 'todo', 'job' => 'todo'], $this->states());

		$this->commands->dispatch(new ConfigureProviderCommand('claude', 'claude-code', '2.1.289'));
		self::assertSame(['host' => 'current', 'provider' => 'done', 'project' => 'todo', 'ready' => 'todo', 'job' => 'todo'], $this->states(), 'done in any order; the first not done is open');

		$this->commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		self::assertSame('current', $this->step('host')->state, 'a host is done only once its check passed');
		self::assertSame('preparing', $this->step('host')->situation);
		$hosts = self::getContainer()->get(HostRepository::class);
		$host = $hosts->findByKey(HostKey::fromString('sarge'));
		self::assertNotNull($host);
		$host->recordCheck(false, 'No Docker', new \DateTimeImmutable());
		$hosts->save($host);
		self::assertSame('failed', $this->step('host')->situation);
		self::assertSame('sarge', $this->step('host')->hostKey, 'a failed check leads to that host');
		$host->recordCheck(true, 'Docker', new \DateTimeImmutable());
		$hosts->save($host);
		self::assertSame(['host' => 'done', 'provider' => 'done', 'project' => 'current', 'ready' => 'todo', 'job' => 'todo'], $this->states());

		$project = $this->commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		self::assertInstanceOf(ProjectId::class, $project);
		$this->commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'claude'));
		$this->commands->dispatch(new CreateEnvironmentCommand('litmind'));
		self::assertSame('current', $this->step('ready')->state);
		self::assertSame('litmind', $this->step('ready')->projectKey, 'it leads to the project being prepared');
		$this->commands->dispatch(new CloneRepositoryCommand('litmind'));
		$this->commands->dispatch(new RunProjectCommandCommand('litmind', RunProjectCommandCommand::SETUP));
		self::assertSame(['host' => 'done', 'provider' => 'done', 'project' => 'done', 'ready' => 'done', 'job' => 'current'], $this->states());
		self::assertSame($project->toString(), $this->step('job')->projectId, 'the last step opens a job on the ready project');

		$page = $this->browser->request('GET', '/');
		self::assertSame($project->toString(), $page->filter('.firstStep.isCurrent button[name=project]')->attr('value'));
		self::assertCount(4, $page->filter('.firstStep.isDone'));

		$this->commands->dispatch(new OpenJobCommand($project->toString(), 'Castings filter by city', 'backlog'));
		self::assertTrue($this->view()->finished());
		$this->browser->request('GET', '/');
		self::assertSelectorNotExists('.firstSteps', 'once a job exists the steps are gone');
	}

	public function testAReadyProjectWithoutAProviderIsNotReadyYet(): void
	{
		$this->commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$this->commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$this->commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git'));
		$this->commands->dispatch(new CreateEnvironmentCommand('litmind'));
		$this->commands->dispatch(new CloneRepositoryCommand('litmind'));
		$this->commands->dispatch(new RunProjectCommandCommand('litmind', RunProjectCommandCommand::SETUP));

		self::assertSame('todo', $this->step('ready')->state);
		self::assertSame('noProvider', $this->step('ready')->situation);
	}

	public function testWithoutABucketPicturesAreLeftOutWhileTheSetupStepsShow(): void
	{
		$this->browser->request('GET', '/profile');
		self::assertResponseIsSuccessful();
		self::assertSelectorNotExists('.pictureField', 'a new installation\'s forms ask only what they need');

		$project = $this->commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		self::assertInstanceOf(ProjectId::class, $project);
		$this->commands->dispatch(new OpenJobCommand($project->toString(), 'Castings filter by city', 'backlog'));
		$this->browser->request('GET', '/profile');
		self::assertSelectorExists('.pictureField', 'once set up, the picture shows, saying a bucket is needed');
	}

	private function view(): FirstStepsView
	{
		return self::getContainer()->get(QueryBus::class)->ask(new FirstStepsQuery(), FirstStepsView::class);
	}

	/**
	 * @return array<string, string>
	 */
	private function states(): array
	{
		return array_column(array_map(static fn (FirstStep $step): array => [$step->name, $step->state], $this->view()->steps), 1, 0);
	}

	private function step(string $name): FirstStep
	{
		foreach ($this->view()->steps as $step) {
			if ($name === $step->name) {
				return $step;
			}
		}
		self::fail('No step '.$name);
	}
}
