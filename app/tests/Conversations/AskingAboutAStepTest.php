<?php

declare(strict_types=1);

namespace App\Tests\Conversations;

use App\Access\Infrastructure\Security\PersonUserProvider;
use App\Conversations\Domain\Message\MessageRepository;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Hosts\Application\Command\AddHostCommand;
use App\Projects\Application\Command\AddProjectCommand;
use App\Runs\Application\Command\NameJobWork;
use App\Runs\Application\Command\RunTurnWork;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use App\Tests\Support\Providers;
use App\Tests\Support\RecordedWork;
use App\Tests\Support\StandInContainers;
use App\Tests\Support\Steps;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects the way out of a setup that stopped for a cause Barney does not know
 * (docs/decisions/2026-12-01-saying-why.md): its page offers to ask the project's agent, which
 * opens a job in that project whose first message says which step stopped and what it printed,
 * and starts the agent's turn; only on the person's asking, and only when something stopped.
 */
final class AskingAboutAStepTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;
	use Providers;
	use Steps;

	private KernelBrowser $browser;

	private StandInContainers $containers;

	private RecordedWork $work;

	private ProjectId $project;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		self::resetLimits();
		$this->containers = new StandInContainers();
		$container->set(ProjectContainers::class, $this->containers);
		$this->work = new RecordedWork();
		$container->set(WorkQueue::class, $this->work);
		$person = self::person();
		$this->browser->loginUser($container->get(PersonUserProvider::class)->loadUserByIdentifier($person['email']));
		self::provider();
		$commands = $container->get(CommandBus::class);
		$commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$project = $commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		self::assertInstanceOf(ProjectId::class, $project);
		$this->project = $project;
		$commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'claude'));
		self::runStep('litmind', 'create');
		self::runStep('litmind', 'clone');
		$this->work->queued = [];
	}

	public function testAStepThatStoppedForAnUnknownCauseCanBeAskedOfTheAgent(): void
	{
		$this->containers->exitCode = 2;
		$this->containers->printed = "composer install\n  Problem 1\n    - Root composer.json requires php ^8.5 but your php version (8.4.11) does not satisfy that requirement.\n";
		self::runStep('litmind', 'setup');

		$page = $this->browser->request('GET', '/settings/projects/litmind');
		$ask = $page->filter('form[action$="/jobs/about-step/litmind"]');
		self::assertSame('Ask Claude to look', trim($ask->filter('button')->text()));
		$this->browser->request('POST', '/jobs/about-step/litmind', ['_token' => $ask->filter('input[name=_token]')->attr('value')]);

		$location = (string) $this->browser->getResponse()->headers->get('Location');
		self::assertMatchesRegularExpression('#^/jobs/[0-9a-f-]{36}$#D', $location, 'Its job opens');
		$messages = self::getContainer()->get(MessageRepository::class)->ofJob($this->project, substr($location, 6));
		self::assertCount(1, $messages);
		self::assertStringContainsString('The setup step of this project\'s environment stopped', $messages[0]->body());
		self::assertStringContainsString('requires php ^8.5 but your php version (8.4.11)', $messages[0]->body(), 'With what the step printed');
		$queued = array_map(static fn (array $item): string => $item['work']::class, $this->work->queued);
		self::assertContains(RunTurnWork::class, $queued, 'The agent\'s turn is started');
		self::assertContains(NameJobWork::class, $queued);
	}

	public function testWithNothingStoppedNothingIsAsked(): void
	{
		$this->containers->exitCode = 2;
		self::runStep('litmind', 'setup');
		$token = $this->browser->request('GET', '/settings/projects/litmind')->filter('form[action$="/jobs/about-step/litmind"] input[name=_token]')->attr('value');
		$this->containers->exitCode = 0;
		self::runStep('litmind', 'setup');
		$this->browser->request('GET', '/settings/projects/litmind');
		self::assertSelectorNotExists('form[action$="/jobs/about-step/litmind"]', 'Offered only for a step that stopped');

		$this->browser->request('POST', '/jobs/about-step/litmind', ['_token' => $token]);

		self::assertResponseRedirects('/settings/projects/litmind');
		self::assertSame([], $this->work->queued, 'No turn, no tokens spent');
	}
}
