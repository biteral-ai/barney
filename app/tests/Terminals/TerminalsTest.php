<?php

declare(strict_types=1);

namespace App\Tests\Terminals;

use App\Environments\Domain\Environment\Environment;
use App\Environments\Domain\Environment\EnvironmentId;
use App\Environments\Domain\Environment\EnvironmentRepository;
use App\Environments\Domain\Environment\Repository;
use App\Environments\Domain\Environment\RepositoryHosting;
use App\Environments\Domain\Environment\SshAddress;
use App\Projects\Application\Command\AddProjectCommand;
use App\Projects\Application\Query\ListProjectsQuery;
use App\Projects\Application\Query\ProjectsView;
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
 * Protects what the terminal logs panel tells: only to someone signed in; a project's step output
 * under the project's name, running, then done or failed as that step ended; nothing for a project
 * that never ran a step; a text the panel already holds not sent again, a changed one sent.
 */
final class TerminalsTest extends WebTestCase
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
		$this->environmentPrinting('litmind', "Cloning into '/work/litmind'...\n");

		$this->browser->request('GET', '/terminals/live');

		self::assertResponseRedirects();
		self::assertStringNotContainsString('Cloning', (string) $this->browser->getResponse()->getContent());
	}

	public function testAStepsOutputIsShownUnderItsProjectWhileItRunsAndHowItEnded(): void
	{
		$this->environmentPrinting('litmind', "Cloning into '/work/litmind'...\n");
		self::getContainer()->get(CommandBus::class)->dispatch(new AddProjectCommand('wheeeels', 'Wheeeels'));
		self::signIn($this->browser);

		$terminals = $this->live();
		self::assertCount(1, $terminals, 'a project that never ran a step has no terminal');
		self::assertSame('project:litmind', $terminals[0]['key']);
		self::assertSame('Litmind', $terminals[0]['title']);
		self::assertSame('running', $terminals[0]['state']);
		self::assertSame("Cloning into '/work/litmind'...\n", $terminals[0]['text']);

		$this->change('litmind', static fn (Environment $environment) => $environment->finish('step-clone-1', null, [], new \DateTimeImmutable()));
		self::assertSame('done', $this->live()[0]['state'], 'a step that ended without a failure');

		$this->change('litmind', static function (Environment $environment): void {
			$environment->begin('setup', 'step-setup-1', new \DateTimeImmutable());
			$environment->take('step-setup-1', new \DateTimeImmutable());
			$environment->heard('step-setup-1', "make: *** [init] Error 2\n", new \DateTimeImmutable());
			$environment->finish('step-setup-1', 'The setup failed.', [], new \DateTimeImmutable());
		});
		$terminals = $this->live();
		self::assertSame('failed', $terminals[0]['state'], 'a step that failed');
		self::assertSame("make: *** [init] Error 2\n", $terminals[0]['text'], 'only the last step\'s output');
	}

	public function testATextThePanelHoldsIsNotSentAgainAndAChangedOneIs(): void
	{
		$this->environmentPrinting('litmind', "Step 1/9\n");
		self::signIn($this->browser);
		$version = $this->live()[0]['version'];

		$unchanged = $this->live(['project:litmind' => $version])[0];
		self::assertNull($unchanged['text'], 'held already');
		self::assertSame($version, $unchanged['version']);

		$this->change('litmind', static fn (Environment $environment) => $environment->heard('step-clone-1', "Step 2/9\n", new \DateTimeImmutable()));
		$changed = $this->live(['project:litmind' => $version])[0];
		self::assertSame("Step 1/9\nStep 2/9\n", $changed['text'], 'what was printed since comes with it');
		self::assertNotSame($version, $changed['version']);
	}

	public function testEveryPageCarriesThePanelButAPartsRefreshDoesNot(): void
	{
		$this->environmentPrinting('litmind', "Cloning into '/work/litmind'...\n");
		self::signIn($this->browser);

		$page = $this->browser->request('GET', '/settings/appearance');
		self::assertResponseIsSuccessful();
		/** @var array{terminals: list<array{key: string}>} $snapshot */
		$snapshot = json_decode((string) $page->filter('[data-controller=terminals]')->attr('data-terminals-snapshot-value'), true, flags: \JSON_THROW_ON_ERROR);
		self::assertSame('project:litmind', $snapshot['terminals'][0]['key']);

		$this->browser->request('GET', '/settings/appearance', server: ['HTTP_X_REQUESTED_WITH' => 'refresh']);
		self::assertResponseIsSuccessful();
		self::assertSelectorNotExists('[data-controller=terminals]', 'a refresh keeps only its own part: the panel would be carried for nothing');
	}

	/**
	 * A project with its environment running a step that has printed `text`.
	 */
	private function environmentPrinting(string $key, string $text): void
	{
		$container = self::getContainer();
		$container->get(CommandBus::class)->dispatch(new AddProjectCommand($key, ucfirst($key)));
		$now = new \DateTimeImmutable();
		$environment = Environment::configure(EnvironmentId::generate(), ProjectId::fromString($this->projectId($key)), $key, 'sarge', null, new Repository(RepositoryHosting::GitHub, new SshAddress('git', 'github.com', 22, 'owner/'.$key.'.git')), [], [], null, null, $now);
		$environment->begin('clone', 'step-clone-1', $now);
		$environment->take('step-clone-1', $now);
		$environment->heard('step-clone-1', $text, $now);
		$container->get(EnvironmentRepository::class)->add($environment);
	}

	/**
	 * Changes a project's environment as the worker would: read afresh (each request clears what
	 * the test held), changed, saved.
	 *
	 * @param callable(Environment): mixed $change
	 */
	private function change(string $key, callable $change): void
	{
		$environments = self::getContainer()->get(EnvironmentRepository::class);
		$environment = $environments->ofProject(ProjectId::fromString($this->projectId($key)));
		self::assertNotNull($environment);
		$change($environment);
		$environments->save($environment);
	}

	/**
	 * @param array<string, string> $known
	 *
	 * @return list<array{key: string, title: string, run: string, state: string, heard: int, version: string, text: ?string}>
	 */
	private function live(array $known = []): array
	{
		$this->browser->request('GET', '/terminals/live', ['known' => $known]);
		self::assertResponseIsSuccessful();
		/** @var array{terminals: list<array{key: string, title: string, run: string, state: string, heard: int, version: string, text: ?string}>} $answer */
		$answer = json_decode((string) $this->browser->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

		return $answer['terminals'];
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
}
