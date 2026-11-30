<?php

declare(strict_types=1);

namespace App\Tests\Dashboard;

use App\Environments\Application\Figures\Figures;
use App\Environments\Application\Port\FiguresStore;
use App\Jobs\Application\Command\OpenJobCommand;
use App\Jobs\Domain\Job\JobId;
use App\Projects\Application\Command\AddProjectCommand;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects what the dashboard tells: only to someone signed in; each agent's turn in its own
 * project, under its job's title, its provider shown working; the tokens of a turn that ended
 * counted for its provider and its project; containers' figures the sampler stopped updating
 * never shown as if they were current; Barney opened at its root shows it with no project chosen,
 * and a project chosen on it is chosen and comes back to it.
 */
final class DashboardTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;

	private KernelBrowser $browser;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		self::resetLimits();
	}

	public function testAStrangerIsNotToldAnything(): void
	{
		$this->browser->request('GET', '/dashboard/live');

		self::assertResponseRedirects();
		self::assertStringNotContainsString('projects', (string) $this->browser->getResponse()->getContent());
	}

	public function testTheRootIsTheDashboardWithNoProjectChosenAndChoosingOnItComesBack(): void
	{
		$commands = self::getContainer()->get(CommandBus::class);
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$commands->dispatch(new AddProjectCommand('wheeeels', 'Wheeeels'));
		$job = $commands->dispatch(new OpenJobCommand($this->projectId('wheeeels'), 'Route export drops the last point', 'backlog'));
		\assert($job instanceof JobId);
		self::signIn($this->browser);

		$page = $this->browser->request('GET', '/dashboard');
		$form = $page->filter('form[data-dashboard-target=choose]')->form(['project' => $this->projectId('wheeeels')]);
		$this->browser->submit($form);
		self::assertResponseRedirects('/dashboard', null, 'chosen on the dashboard, back to it');
		$page = $this->browser->followRedirect();
		self::assertSame('wheeeels', $page->filter('[data-controller=dashboard]')->attr('data-dashboard-chosen-value'));
		self::assertSelectorTextContains('.projectHeaderName', 'Wheeeels');
		self::assertSelectorTextContains('.jobList', 'Route export drops the last point');

		$page = $this->browser->request('GET', '/');
		self::assertResponseIsSuccessful();
		self::assertSame('', $page->filter('[data-controller=dashboard]')->attr('data-dashboard-chosen-value'), 'the root chooses no project');
		self::assertSelectorNotExists('.projectHeader', 'the left column leaves the project out');
		self::assertSame(['Litmind', 'Wheeeels'], $page->filter('.projectChoiceItem .projectChoiceName')->each(static fn ($name): string => trim($name->text())), 'every project to choose from in its place');
		self::assertSelectorTextNotContains('body', 'Route export drops the last point');

		$this->browser->submit($page->filter('.projectChoiceItem')->reduce(static fn ($row): bool => str_contains($row->text(), 'Litmind'))->form());
		self::assertResponseRedirects('/dashboard', null, 'chosen from the list on the dashboard, back to it');
		$this->browser->followRedirect();
		self::assertSelectorTextContains('.projectHeaderName', 'Litmind');
		$this->browser->request('GET', '/');

		$this->browser->request('GET', '/jobs/new');
		self::assertResponseRedirects('/', null, 'no project chosen: a new job sends to the dashboard');
		$this->browser->request('GET', '/jobs/'.$job->toString());
		self::assertResponseRedirects('/');
	}

	public function testEachTurnIsShownInItsProjectAndItsTokensAreCounted(): void
	{
		$commands = self::getContainer()->get(CommandBus::class);
		$commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$commands->dispatch(new AddProjectCommand('wheeeels', 'Wheeeels'));
		$projects = [];
		foreach (self::getContainer()->get(QueryBus::class)->ask(new ListProjectsQuery(), ProjectsView::class)->projects as $project) {
			$projects[$project->key] = $project->id;
		}
		$job = $commands->dispatch(new OpenJobCommand($projects['litmind'], 'Castings filter by city', 'backlog'));
		\assert($job instanceof JobId);
		$turns = self::getContainer()->get(TurnRepository::class);
		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

		$running = Turn::queue(TurnId::generate(), ProjectId::fromString($projects['litmind']), 'litmind', $job->toString(), 'claude', 'Why?', null, $now->modify('-1 minute'));
		$running->start($now->modify('-50 seconds'));
		$running->read(10, ['Reading src/Castings/Search.php']);
		$turns->add($running);
		$ended = Turn::queue(TurnId::generate(), ProjectId::fromString($projects['wheeeels']), 'wheeeels', JobId::generate()->toString(), 'claude', 'And this?', null, $now->modify('-40 minutes'));
		$ended->start($now->modify('-39 minutes'));
		$ended->finish('Because.', null, [['model' => 'opus', 'input' => 1000, 'output' => 500, 'cacheRead' => 0, 'cacheWrite' => 0]], $now->modify('-30 minutes'));
		$turns->add($ended);
		$old = Turn::queue(TurnId::generate(), ProjectId::fromString($projects['wheeeels']), 'wheeeels', JobId::generate()->toString(), 'claude', 'Long ago?', null, $now->modify('-3 days'));
		$old->start($now->modify('-3 days'));
		$old->finish('Yes.', null, [['model' => 'opus', 'input' => 70000, 'output' => 0, 'cacheRead' => 0, 'cacheWrite' => 0]], $now->modify('-3 days'));
		$turns->add($old);

		self::signIn($this->browser);
		$picture = $this->live();
		$byKey = array_column($picture['projects'], null, 'key');

		self::assertCount(1, $byKey['litmind']['turns']);
		self::assertSame('Castings filter by city', $byKey['litmind']['turns'][0]['job']);
		self::assertSame('Reading src/Castings/Search.php', $byKey['litmind']['turns'][0]['action']);
		self::assertSame([], $byKey['wheeeels']['turns'], 'a turn is shown only in its own project');
		self::assertSame(1, $picture['barney']['answering']);
		self::assertSame(1500, $byKey['wheeeels']['tokens'], 'the last day only');
		self::assertSame(0, $byKey['litmind']['tokens']);
		self::assertNotNull($byKey['wheeeels']['lastTurnEndedAt']);
	}

	public function testFiguresTheSamplerStoppedUpdatingAreNotShown(): void
	{
		self::getContainer()->get(CommandBus::class)->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		$store = new class implements FiguresStore {
			public ?Figures $figures = null;

			public function save(Figures $figures): void
			{
				$this->figures = $figures;
			}

			public function latest(): ?Figures
			{
				return $this->figures;
			}
		};
		self::getContainer()->set(FiguresStore::class, $store);
		self::signIn($this->browser);

		$store->figures = Figures::fromArray(['takenAt' => new \DateTimeImmutable('-1 minute')->format(\DATE_ATOM), 'hosts' => [], 'projects' => ['litmind' => ['projectKey' => 'litmind', 'hostId' => 'h', 'containerName' => 'barney-litmind', 'total' => null, 'containers' => [['name' => 'php', 'cpu' => 1, 'memory' => 10, 'limit' => 20, 'processes' => 1]], 'failure' => null, 'history' => [], 'recent' => ['php' => [[3.5, 50.5], [1.5, 60.5]]]]]]);
		$old = $this->live();
		self::assertFalse($old['figuresCurrent']);
		self::assertNull($old['projects'][0]['figures']);

		$store->figures = Figures::fromArray(['takenAt' => new \DateTimeImmutable('now')->format(\DATE_ATOM)] + $store->figures->toArray());
		$current = $this->live();
		self::assertTrue($current['figuresCurrent']);
		self::assertSame('php', $current['projects'][0]['figures']['containers'][0]['name'] ?? null);
		self::assertSame([[3.5, 50.5], [1.5, 60.5]], $current['projects'][0]['figures']['containers'][0]['recent'] ?? null, 'each container with its last CPU and memory readings');
	}

	private function projectId(string $key): string
	{
		foreach (self::getContainer()->get(QueryBus::class)->ask(new ListProjectsQuery(), ProjectsView::class)->projects as $project) {
			if ($key === $project->key) {
				return $project->id;
			}
		}
		self::fail('No project '.$key);
	}

	/**
	 * The picture as /dashboard/live answers it (DashboardJson), in the parts these tests read.
	 *
	 * @return array{barney: array{answering: int}, figuresCurrent: bool, projects: list<array{key: string, turns: list<array{job: ?string, action: ?string}>, tokens: int, lastTurnEndedAt: ?int, figures: ?array{containers: list<array{name: string, recent: list<array{float, float}>}>}}>}
	 */
	private function live(): array
	{
		$this->browser->request('GET', '/dashboard/live');
		self::assertResponseIsSuccessful();
		/** @var array{barney: array{answering: int}, figuresCurrent: bool, projects: list<array{key: string, turns: list<array{job: ?string, action: ?string}>, tokens: int, lastTurnEndedAt: ?int, figures: ?array{containers: list<array{name: string, recent: list<array{float, float}>}>}}>} $picture */
		$picture = json_decode((string) $this->browser->getResponse()->getContent(), true, 64, \JSON_THROW_ON_ERROR);

		return $picture;
	}
}
