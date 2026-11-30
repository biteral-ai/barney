<?php

declare(strict_types=1);

namespace App\Tests\Providers\Presentation;

use App\Projects\Application\Command\AddProjectCommand;
use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\Provider;
use App\Providers\Domain\Provider\ProviderId;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Identifier\ProjectId;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects how a provider's use is shown, in the left column and on its Settings page: the week's
 * limit only for a subscription; for an API key, paid per token, what was spent this month and
 * today, even when it reported limits while it was a subscription.
 */
final class UsageAsPaidForTest extends WebTestCase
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
		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$providers = self::getContainer()->get(ProviderRepository::class);
		$add = static function (string $key, ProviderKind $kind, CredentialKind $credential) use ($providers, $now): Provider {
			$provider = Provider::add(ProviderId::generate(), $key, ucfirst($key), $kind, '1.0.0', str_repeat('a', 64), $now);
			$provider->setCredential($credential, 'encrypted');
			$providers->add($provider);

			return $provider;
		};
		$subscription = $add('claude', ProviderKind::ClaudeCode, CredentialKind::SubscriptionToken);
		$subscription->reportLimits(0.4, $now->modify('+3 days'), null, null, $now);
		$apiKey = $add('anthropic', ProviderKind::ClaudeCode, CredentialKind::ApiKey);
		$apiKey->reportLimits(0.9, $now->modify('+3 days'), null, null, $now);
		$apiKey->spend(0.75, $now);
		$gemini = $add('gemini', ProviderKind::OpencodeGoogle, CredentialKind::ApiKey);
		$gemini->spend(1.5, $now);
		foreach ([$subscription, $apiKey, $gemini] as $provider) {
			$providers->save($provider);
		}

		$project = self::getContainer()->get(CommandBus::class)->dispatch(new AddProjectCommand('litmind', 'Litmind'));
		\assert($project instanceof ProjectId);
		self::signIn($this->browser);
		$this->browser->submit($this->browser->request('GET', '/dashboard')->filter('form[data-dashboard-target=choose]')->form(['project' => $project->toString()]));
	}

	public function testTheLeftColumnShowsTheWeekOnlyForASubscription(): void
	{
		$blocks = $this->browser->request('GET', '/jobs/new')->filter('.usageBlock')->each(static fn ($block): array => [$block->filter('.usageLabel')->text(), $block->filter('.usageAmount')->text(), $block->filter('.usageLine')->count() > 0 ? $block->filter('.usageLine')->text() : (string) $block->attr('title'), $block->filter('.barneyMeter')->count()]);

		self::assertSame(['Claude, this week', '40%'], \array_slice($blocks[0], 0, 2));
		self::assertStringStartsWith('Claude: 40% of the week used; at an even pace it would be', $blocks[0][2], 'the pace and when the week starts again, in the tooltip');
		self::assertSame(1, $blocks[0][3], 'the week as a Meter');
		self::assertSame(['Anthropic, this month', '$0.75', '$0.75 today', 0], $blocks[1], 'an API key: its spending, not its old limits');
		self::assertSame(['Gemini, this month', '$1.50', '$1.50 today', 0], $blocks[2]);
		self::assertCount(3, $blocks);
	}

	public function testAnApiKeysPageShowsItsSpendingNotLimits(): void
	{
		$this->browser->request('GET', '/settings/providers/anthropic');

		self::assertSelectorTextContains('body', 'Spending');
		self::assertSelectorTextContains('body', '$0.75');
		self::assertSelectorTextNotContains('body', 'Usage limits');

		$this->browser->request('GET', '/settings/providers/claude');
		self::assertSelectorTextContains('body', 'Usage limits');
		self::assertSelectorTextNotContains('body', 'Spending');
	}
}
