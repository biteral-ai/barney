<?php

declare(strict_types=1);

namespace App\Tests\Conversations;

use App\Conversations\Application\Command\AgentBusy;
use App\Conversations\Application\Command\DiscardJobCommand;
use App\Conversations\Application\Command\PostMessageCommand;
use App\Conversations\Application\Command\StartConversationCommand;
use App\Conversations\Application\Query\ThreadQuery;
use App\Conversations\Application\Query\ThreadView;
use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Environments\Application\Port\ProjectContainers;
use App\Hosts\Application\Command\AddHostCommand;
use App\Jobs\Application\Command\OpenJobCommand;
use App\Jobs\Application\Query\JobView;
use App\Jobs\Application\Query\ShowJobQuery;
use App\Projects\Application\Command\AddProjectCommand;
use App\Providers\Application\Command\ConfigureProviderCommand;
use App\Providers\Application\Command\SetProviderCredentialCommand;
use App\Providers\Application\Port\AgentProgram;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Application\Query\FindProviderQuery;
use App\Providers\Application\Query\ProviderView;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Infrastructure\ClaudeCode\ClaudeCodeProgram;
use App\Runs\Application\Command\TurnStepper;
use App\Runs\Application\Port\TurnRunner;
use App\Runs\Application\Query\JobTurnsQuery;
use App\Runs\Application\Query\JobTurnsView;
use App\Runs\Domain\Turn\Turn;
use App\Runs\Domain\Turn\TurnId;
use App\Runs\Domain\Turn\TurnRepository;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\StandInContainers;
use App\Tests\Support\StandInRunner;
use App\Tests\Support\Steps;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Protects a job's conversation, with the container replaced by a stand-in (and the worker's
 * work done at once, as in every test): the person's message starts a turn and the reply joins
 * the conversation, with its tokens kept and the job back with the owner; a conversation stays in
 * its project; one turn at a time per job; a turn that cannot start says why, in the conversation.
 * Starting a job by writing: it is named by the program's lightest model, with no tools and no
 * session of its own, the naming's tokens counted in the job's cost; when it cannot be named, the
 * message's first words stand in. A provider refusing a turn is kept in its own words: the key
 * (401) until a turn is let in, another lasting reason (no credit) until a turn goes through. Deleting a job takes its conversation and turns with it, and is
 * refused while Barney works on it.
 */
final class ConversationTest extends KernelTestCase
{
	use FreshDatabase;
	use Steps;

	private CommandBus $commands;

	private QueryBus $queries;

	private StandInRunner $runner;

	private string $litmind;

	private string $job;

	protected function setUp(): void
	{
		self::bootKernel();
		$container = self::getContainer();
		self::resetDatabase($container->get(EntityManagerInterface::class));
		$this->runner = new StandInRunner();
		$container->set(TurnRunner::class, $this->runner);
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
		$this->queries = $container->get(QueryBus::class);

		$this->commands->dispatch(new AddHostCommand('sarge', 'Sarge', '192.0.2.1'));
		$this->commands->dispatch(new ConfigureProviderCommand('claude', 'claude-code', '2.1.289'));
		$this->commands->dispatch(new SetProviderCredentialCommand('claude', 'subscription-token', 'sk-ant-oat01-thisisnotarealtokenbutlongenough'));
		$litmind = $this->commands->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		self::assertInstanceOf(ProjectId::class, $litmind);
		$this->litmind = $litmind->toString();
		$this->commands->dispatch(new ConfigureEnvironmentCommand('litmind', 'sarge', 'git@github.com:litmind/litmind-web.git', provider: 'claude'));
		self::runStep('litmind', 'create');
		self::runStep('litmind', 'clone');
		$job = $this->commands->dispatch(new OpenJobCommand($this->litmind, 'Scene feed fails for authors without a city', 'sentry'));
		self::assertInstanceOf(\Stringable::class, $job);
		$this->job = (string) $job;
	}

	public function testAMessageGetsBarneysReplyAndTheJobComesBack(): void
	{
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Why does the feed fail?'));

		$messages = $this->thread()->messages;
		self::assertCount(2, $messages);
		self::assertSame(['person', 'barney'], [$messages[0]->author, $messages[1]->author]);
		self::assertSame('Because.', $messages[1]->body);
		self::assertSame('owner', $this->queries->ask(new ShowJobQuery($this->litmind, $this->job), JobView::class)->turn);

		$turns = $this->queries->ask(new JobTurnsQuery($this->litmind, $this->job), JobTurnsView::class);
		self::assertSame(100, $turns->totalTokens, 'The turn\'s tokens are in the ledger');
		self::assertSame(['Read README.md'], $turns->turns[0]->progress);
		self::assertNotEmpty($this->runner->cleaned, 'The turn\'s folder is removed');
		self::assertStringContainsString('Scene feed fails for authors without a city', $this->runner->files?->files['instructions.md'] ?? '', 'The agent is told which job it works on');
	}

	public function testALineLongerThanOneReadDoesNotHoldTheTurnUp(): void
	{
		// A tool's result of more than one read, on one line, before the answer.
		$this->runner->answer = '{"type":"user","message":{"content":[{"type":"tool_result","content":"'.str_repeat('x', TurnStepper::CHUNK + 4096).'"}]}}'."\n".$this->runner->answer;

		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Why does the feed fail?'));

		self::assertSame('Because.', $this->thread()->messages[1]->body, 'The turn reads past the long line and ends on its answer');
	}

	public function testWhatATurnCostIsAddedToItsProvidersSpending(): void
	{
		$this->runner->answer = str_replace('"type":"result","is_error":false,', '"type":"result","is_error":false,"total_cost_usd":0.25,', $this->runner->answer);
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Why does the feed fail?'));
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'And how do we fix it?'));

		$provider = $this->queries->ask(new FindProviderQuery('claude'), ProviderView::class);
		self::assertEqualsWithDelta(0.5, $provider->spentToday, 1e-9);
		self::assertEqualsWithDelta(0.5, $provider->spentThisMonth, 1e-9);
	}

	public function testARefusedTokenMarksItsProviderUntilATurnIsLetInAgain(): void
	{
		$accepted = $this->runner->answer;
		$this->runner->answer = '{"type":"system","subtype":"api_retry","error_status":401,"error":"authentication_failed"}'."\n".'{"type":"result","subtype":"success","is_error":true,"result":"Failed to authenticate. API Error: 401 OAuth access token is invalid.","terminal_reason":"api_error","api_error_status":401}'."\n";
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Why does the feed fail?'));
		self::assertNotNull($this->provider()->credentialRefusedAt, 'Claude Code\'s 401 marks the token refused');
		self::assertStringContainsString('OAuth access token is invalid', (string) $this->provider()->credentialProblem, 'in the provider\'s own words');

		$this->runner->answer = '{"type":"result","is_error":true,"result":"Overloaded.","api_error_status":529}'."\n";
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Again?'));
		self::assertNotNull($this->provider()->credentialRefusedAt, 'a turn failing for another reason says nothing about the token');

		$this->runner->answer = $accepted;
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'And now?'));
		self::assertNull($this->provider()->credentialRefusedAt, 'a turn let in ends the refusal');

		$this->runner->answer = '{"type":"result","is_error":true,"result":"Overloaded.","api_error_status":529}'."\n";
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Once more?'));
		self::assertNull($this->provider()->credentialRefusedAt, 'and another failure does not mark it');
	}

	public function testATurnRefusedForALastingReasonIsShownInTheProvidersWordsUntilOneGoesThrough(): void
	{
		$accepted = $this->runner->answer;
		$this->runner->answer = '{"type":"result","is_error":true,"result":"API Error: 400 Your credit balance is too low to access the Anthropic API.","api_error_status":400}'."\n";
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Why does the feed fail?'));
		self::assertStringContainsString('credit balance is too low', (string) $this->provider()->rejection);
		self::assertNull($this->provider()->credentialRefusedAt, 'Not a refused key');

		$this->runner->answer = '{"type":"result","is_error":true,"result":"Rate limited.","api_error_status":429}'."\n";
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Again?'));
		self::assertStringContainsString('credit balance is too low', (string) $this->provider()->rejection, 'A passing refusal (429) says nothing');

		$this->runner->answer = $accepted;
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'And now?'));
		self::assertNull($this->provider()->rejection, 'A turn that goes through ends it');
	}

	public function testTheNextMessageResumesTheConversation(): void
	{
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Why does the feed fail?'));
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'And how do we fix it?'));

		self::assertNotNull($this->runner->turn);
		$command = $this->runner->turn->command;
		$at = array_search('--resume', $command, true);
		self::assertIsInt($at, 'The second turn resumes the first one\'s session');
		self::assertSame('9c8b7a6f-5e4d-4c3b-a2a1-0f9e8d7c6b5a', $command[$at + 1]);
	}

	public function testATurnRunsAtTheEffortChosenOrTheRecommendedOne(): void
	{
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Why does the feed fail?'));
		self::assertNotNull($this->runner->turn);
		$command = $this->runner->turn->command;
		self::assertSame('medium', $command[(int) array_search('--effort', $command, true) + 1], 'None chosen: the recommended one');

		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Think harder.', 'max'));
		$command = $this->runner->turn->command;
		self::assertSame('max', $command[(int) array_search('--effort', $command, true) + 1]);
	}

	public function testAnEffortTheProviderDoesNotOfferIsRefusedAndNothingIsWritten(): void
	{
		try {
			$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Why does the feed fail?', 'extreme'));
			self::fail('An unknown effort was taken');
		} catch (\InvalidArgumentException $refused) {
			self::assertStringContainsString('effort', $refused->getMessage());
		}
		self::assertSame([], $this->thread()->messages, 'The message was not kept either');
	}

	public function testATurnRunsOnTheModelChosenOrTheProgramsDefault(): void
	{
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Why does the feed fail?'));
		self::assertNotNull($this->runner->turn);
		$command = $this->runner->turn->command;
		self::assertSame('claude-sonnet-5-5', $command[(int) array_search('--model', $command, true) + 1], 'None chosen: the default');

		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Think it through.', model: 'claude-opus-5-5'));
		$command = $this->runner->turn->command;
		self::assertSame('claude-opus-5-5', $command[(int) array_search('--model', $command, true) + 1]);
		$turns = self::getContainer()->get(TurnRepository::class)->ofJob($this->job);
		self::assertSame([null, 'claude-opus-5-5'], array_map(static fn (Turn $turn): ?string => $turn->model(), $turns), 'Each turn records the model chosen');
	}

	public function testAModelTheProviderDoesNotOfferIsRefusedAndNothingIsWritten(): void
	{
		try {
			$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Why does the feed fail?', model: 'claude-opus-5-5; rm -rf /'));
			self::fail('An unknown model was taken');
		} catch (\InvalidArgumentException $refused) {
			self::assertStringContainsString('model', $refused->getMessage());
		}
		self::assertSame([], $this->thread()->messages, 'The message was not kept either');
	}

	public function testAConversationStaysInItsProject(): void
	{
		$other = $this->commands->dispatch(new AddProjectCommand('wheeeels', 'Wheeeels'));
		self::assertInstanceOf(ProjectId::class, $other);

		$this->expectException(NotFound::class);
		$this->commands->dispatch(new PostMessageCommand($other->toString(), 'wheeeels', $this->job, 'Ada', 'Hello from another project'));
	}

	public function testOneTurnAtATimePerJob(): void
	{
		// A turn still waiting for the worker.
		self::getContainer()->get(TurnRepository::class)->add(Turn::queue(TurnId::generate(), ProjectId::fromString($this->litmind), 'litmind', $this->job, 'claude', 'First', null, new \DateTimeImmutable()));

		$this->expectException(AgentBusy::class);
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Second'));
	}

	public function testATurnThatCannotStartSaysWhy(): void
	{
		$wheeeels = $this->commands->dispatch(new AddProjectCommand('wheeeels', 'Wheeeels'));
		self::assertInstanceOf(ProjectId::class, $wheeeels);
		$opened = $this->commands->dispatch(new OpenJobCommand($wheeeels->toString(), 'Route export drops the last point', 'backlog'));
		self::assertInstanceOf(\Stringable::class, $opened);
		$job = (string) $opened;

		$this->commands->dispatch(new PostMessageCommand($wheeeels->toString(), 'wheeeels', $job, 'Ada', 'Why?'));

		$messages = $this->queries->ask(new ThreadQuery($wheeeels->toString(), $job), ThreadView::class)->messages;
		self::assertCount(2, $messages);
		self::assertTrue($messages[1]->failure);
		self::assertStringContainsString('no environment', $messages[1]->body);
	}

	public function testWritingStartsAJobThatIsNamedWhileBarneyAnswers(): void
	{
		$job = $this->commands->dispatch(new StartConversationCommand($this->litmind, 'litmind', 'Ada', 'The scene feed fails for every author who has no city set. Why?'));
		self::assertIsString($job);

		$view = $this->queries->ask(new ShowJobQuery($this->litmind, $job), JobView::class);
		self::assertSame('Feed fails without a city', $view->title);
		self::assertSame('owner', $view->turn, 'Barney answered and the job is back with the person');

		$naming = $this->runner->started['title-'.$this->turnsOf($job)->turns[0]->id] ?? null;
		self::assertNotNull($naming, 'The naming ran first, as a turn of the job');
		$at = array_search('--model', $naming->command, true);
		self::assertIsInt($at);
		self::assertSame('haiku', $naming->command[$at + 1], 'It uses the lightest model');
		$tools = array_search('--tools', $naming->command, true);
		self::assertIsInt($tools);
		self::assertSame('', $naming->command[$tools + 1], 'It may use no tool');

		$turns = $this->turnsOf($job);
		self::assertSame(['title', 'answer'], array_map(static fn ($t): string => $t->purpose, $turns->turns));
		self::assertSame(108, $turns->totalTokens, 'The naming\'s tokens count in the job\'s cost');
		self::assertNotNull($this->runner->turn);
		self::assertNotContains('--resume', $this->runner->turn->command, 'The first answer does not resume the naming\'s session');
		self::assertCount(2, $this->queries->ask(new ThreadQuery($this->litmind, $job), ThreadView::class)->messages);
	}

	public function testAJobThatCannotBeNamedTakesItsFirstWords(): void
	{
		$wheeeels = $this->commands->dispatch(new AddProjectCommand('wheeeels', 'Wheeeels'));
		self::assertInstanceOf(ProjectId::class, $wheeeels);

		$job = $this->commands->dispatch(new StartConversationCommand($wheeeels->toString(), 'wheeeels', 'Ada', 'Route export drops the last point of every ride'));
		self::assertIsString($job);

		self::assertSame('Route export drops the last point...', $this->queries->ask(new ShowJobQuery($wheeeels->toString(), $job), JobView::class)->title);
	}

	public function testDeletingAJobTakesItsConversationAndTurns(): void
	{
		$this->commands->dispatch(new PostMessageCommand($this->litmind, 'litmind', $this->job, 'Ada', 'Why does the feed fail?'));

		$this->commands->dispatch(new DiscardJobCommand($this->litmind, $this->job));

		self::assertSame([], $this->thread()->messages);
		self::assertSame([], $this->turnsOf($this->job)->turns);
		$this->expectException(NotFound::class);
		$this->queries->ask(new ShowJobQuery($this->litmind, $this->job), JobView::class);
	}

	public function testAJobIsNotDeletedWhileBarneyWorksOnIt(): void
	{
		self::getContainer()->get(TurnRepository::class)->add(Turn::queue(TurnId::generate(), ProjectId::fromString($this->litmind), 'litmind', $this->job, 'claude', 'First', null, new \DateTimeImmutable()));

		try {
			$this->commands->dispatch(new DiscardJobCommand($this->litmind, $this->job));
			self::fail('The job was deleted while a turn was open');
		} catch (AgentBusy) {
		}
		self::assertSame($this->job, $this->queries->ask(new ShowJobQuery($this->litmind, $this->job), JobView::class)->id);
	}

	private function turnsOf(string $job): JobTurnsView
	{
		return $this->queries->ask(new JobTurnsQuery($this->litmind, $job), JobTurnsView::class);
	}

	private function thread(): ThreadView
	{
		return $this->queries->ask(new ThreadQuery($this->litmind, $this->job), ThreadView::class);
	}

	private function provider(): ProviderView
	{
		return $this->queries->ask(new FindProviderQuery('claude'), ProviderView::class);
	}
}
